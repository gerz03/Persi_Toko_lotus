<?php
declare(strict_types=1);

// MySQL menyesuaikan tanggal akhir bulan, misalnya 31 Mei - 3 bulan = 28/29 Februari.
// Semua perbandingan memakai hari lokal toko, termasuk saat transaksi dikunci.
const H3 = 'DATE_SUB(b.tanggal_kadaluwarsa, INTERVAL 3 MONTH)';
const H6 = 'DATE_SUB(b.tanggal_kadaluwarsa, INTERVAL 6 MONTH)';
const BOLEH_JUAL = "b.status_retur='Normal' AND (b.tanggal_kadaluwarsa IS NULL OR " . H3 . " > ?)";
const RETUR_TERSEDIA = "pr.ketentuan_retur='BisaRetur' AND b.tanggal_rugi IS NULL AND (b.batas_retur IS NULL OR b.batas_retur >= ?)";
const SISA_KDL = "k.jumlah_kadaluwarsa - COALESCE((SELECT SUM(r.jumlah_retur) FROM retur r
    WHERE r.id_kadaluwarsa=k.id_kadaluwarsa AND (r.status_retur <> 'Ditolak' OR r.tanggal_gagal IS NOT NULL)),0)";

function batas_retur_input(array $input): ?string {
    $tanggal = tanggal_opsional($input['batas_retur'] ?? '');
    if ($tanggal === null) tolak(400, 'Tanggal batas retur tidak valid.');
    return $tanggal[0];
}

function ubah_batas_retur(array $input): void {
    $id = id_valid($input['id_batch'] ?? '');
    $batas = batas_retur_input($input);
    transaksi(function () use ($id, $batas) {
        $b = q("SELECT b.tanggal_rugi, b.batas_retur, p.ketentuan_retur
            FROM persediaan b JOIN produk p ON p.id_produk=b.id_produk
            WHERE b.id_persediaan=? FOR UPDATE", [$id])->fetch();
        if (!$b || $b['ketentuan_retur'] !== 'BisaRetur' || $b['tanggal_rugi'])
            tolak(409, 'Batas retur batch ini tidak dapat diubah.');
        if ($b['batas_retur'] && $b['batas_retur'] < hari_ini() &&
            q("SELECT 1 FROM retur WHERE id_persediaan=? AND tanggal_gagal IS NOT NULL
               UNION ALL SELECT 1 FROM barang_kadaluwarsa WHERE id_persediaan=? AND tanggal_rugi IS NOT NULL", [$id,$id])->fetch())
            tolak(409, 'Batas telah lewat dan kerugian sudah dibukukan.');
        q("UPDATE persediaan SET batas_retur=? WHERE id_persediaan=?", [$batas,$id]);
    });
}

function status_batch(array $b): string {
    if (!$b['stok_tersedia']) return 'Habis';
    $hari = hari_ini();
    if ($b['tanggal_kadaluwarsa'] && $b['tanggal_kadaluwarsa'] <= $hari) return 'Kedaluwarsa';
    if ($b['h3'] && $b['h3'] <= $hari) return 'Stop jual';
    if ($b['status_retur'] !== 'Normal') return 'Dalam retur';
    if ($b['ketentuan_retur'] === 'NoRetur' && $b['h6'] && $b['h6'] <= $hari) return 'Prioritas';
    return 'Normal';
}

// Sisa fisik yang belum dipindahkan ke penanganan tetap terlihat di persediaan.
// Simpan tanggal dan harga satu kali agar perubahan harga atau pencatatan KDL
// kemudian tidak menggeser kerugian ke periode lain.
function sinkron_kerugian(): void {
    $hari = hari_ini();
    $h3 = H3;
    $sisa = SISA_KDL;
    transaksi(function () use ($hari, $h3, $sisa) {
        q("UPDATE persediaan b JOIN produk p ON p.id_produk=b.id_produk
            SET b.harga_rugi=p.harga_jual, b.tanggal_rugi=GREATEST($h3, COALESCE(b.tanggal_masuk,$h3),
                IF(p.ketentuan_retur='NoRetur',$h3,DATE_ADD(b.batas_retur, INTERVAL 1 DAY)))
            WHERE b.stok_tersedia>0 AND b.tanggal_rugi IS NULL AND $h3 <= ?
              AND (p.ketentuan_retur='NoRetur' OR b.batas_retur < ?)", [$hari, $hari]);

        // Batas masih berlaku pada tanggal yang diisi. Tanpa batas, tunggu keputusan supplier.
        $lewat = q("SELECT r.id_retur, GREATEST(r.tanggal_catat, DATE_ADD(b.batas_retur, INTERVAL 1 DAY)) AS gagal
            FROM retur r JOIN persediaan b ON b.id_persediaan=r.id_persediaan
            WHERE r.status_retur IN ('Diajukan','ProsesRetur') AND b.batas_retur < ? FOR UPDATE", [$hari]);
        foreach ($lewat->fetchAll() as $r) putuskan_retur($r['id_retur'], 'Ditolak', $r['gagal']);

        // Hanya unit yang belum dialokasikan ke retur. Unit yang gagal dilaporkan dari retur.
        q("UPDATE barang_kadaluwarsa k JOIN persediaan b ON b.id_persediaan=k.id_persediaan
            SET k.tanggal_rugi=GREATEST(DATE(k.tanggal_catat),DATE_ADD(b.batas_retur, INTERVAL 1 DAY)),
                k.nilai_kerugian=($sisa)*k.harga_satuan, k.status_penanganan='Dihapuskan'
            WHERE k.jenis_penanganan='BisaRetur' AND k.tanggal_rugi IS NULL
              AND b.batas_retur < ? AND ($sisa)>0", [$hari]);
    });
}

function rincian_kerugian(string $dari, string $sampai): array {
    // Setiap perpindahan mengurangi sumbernya. Retur dari KDL tidak memotong stok dua kali.
    return q("SELECT rugi.*, p.nama_produk, b.nomor_batch FROM (
        SELECT id_persediaan, COALESCE(tanggal_rugi,DATE(tanggal_rusak)) AS tanggal, 'Barang rusak' AS sebab,
            jumlah_rusak AS jumlah, nilai_kerugian FROM barang_rusak
        UNION ALL
        SELECT id_persediaan, tanggal_rugi, 'Stok diblokir · belum ditangani',
            stok_tersedia, stok_tersedia*harga_rugi FROM persediaan WHERE stok_tersedia>0 AND tanggal_rugi IS NOT NULL
        UNION ALL
        SELECT k.id_persediaan, k.tanggal_rugi, 'Penanganan tanpa retur', " . SISA_KDL . ", k.nilai_kerugian
            FROM barang_kadaluwarsa k WHERE k.tanggal_rugi IS NOT NULL
        UNION ALL
        SELECT id_persediaan, tanggal_gagal, 'Retur gagal', jumlah_retur, nilai_kerugian
            FROM retur WHERE status_retur='Ditolak' AND tanggal_gagal IS NOT NULL
        ) rugi JOIN persediaan b ON b.id_persediaan=rugi.id_persediaan
        JOIN produk p ON p.id_produk=b.id_produk
        WHERE rugi.tanggal BETWEEN ? AND ? AND rugi.jumlah>0 ORDER BY rugi.tanggal DESC,p.nama_produk,b.nomor_batch",
        [$dari, $sampai])->fetchAll();
}
