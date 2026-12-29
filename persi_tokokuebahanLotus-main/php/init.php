<?php
// Persiapan basis data MySQL: membuat basis data dan seluruh tabel (sesuai ERD), memindahkan data dari skema lama bila ada,
// mengisi akun awal dan produk contoh bila masih kosong. Dijalankan sebelum server: php php/init.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (in_array('--cloud', $argv, true)) putenv('LOTUS_CLOUD=1');
require __DIR__ . '/lib.php';

function jalankan_sql(string $berkas, bool $lewatiTabelAda = false): void {
    foreach (preg_split('/;\s*(\r?\n|$)/', (string) file_get_contents($berkas)) as $stmt) {
        $stmt = trim($stmt);
        if ($lewatiTabelAda && preg_match('/^CREATE TABLE (\w+)/', $stmt, $m) && ada_tabel($m[1])) continue;   // skrip SQL memakai CREATE TABLE polos; tabel yang sudah ada dilewati di sini
        if ($stmt !== '') pdo()->exec($stmt);
    }
}
function ada_tabel(string $t): bool { try { pdo()->query("SELECT 1 FROM `$t` LIMIT 0"); return true; } catch (PDOException $e) { return false; } }
function ada_kolom(string $t, string $k): bool { try { pdo()->query("SELECT `$k` FROM `$t` LIMIT 0"); return true; } catch (PDOException $e) { return false; } }

const FILE_SQL = ['akun_pengguna.sql', 'supplier.sql', 'produk.sql', 'operasional.sql', 'sesi.sql'];
function buat_tabel(): void { foreach (FILE_SQL as $f) jalankan_sql(cfg()['paths']['sql'] . DIRECTORY_SEPARATOR . $f, true); }

// Memindahkan data dari skema lama (ID angka, nama kolom lama) ke skema ERD (ID varchar 20 berformat kode).
function migrasi_skema_lama(): void {
    if (!ada_kolom('akun_pengguna', 'kata_sandi_hash') && !ada_tabel('akun_pengguna_lama')) return;
    echo "Memindahkan data lama ke skema ERD...\n";
    $pdo = pdo();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $lama = ['akun_pengguna', 'produk', 'supplier', 'batch_persediaan', 'restock', 'detail_restock', 'repack', 'penjualan', 'detail_penjualan', 'retur_produk', 'retur_supplier', 'barang_rusak', 'barang_kedaluwarsa', 'pengeluaran_operasional'];
    foreach ($lama as $t) if (ada_tabel($t) && !ada_tabel($t . '_lama')) $pdo->exec("CREATE TABLE `{$t}_lama` AS SELECT * FROM `$t`");
    foreach (array_merge($lama, ['persediaan', 'restok', 'detail_restok', 'retur', 'barang_kadaluwarsa']) as $t) $pdo->exec("DROP TABLE IF EXISTS `$t`");
    buat_tabel();

    $id = fn(string $p, string $k) => "CONCAT('$p', LPAD($k, 4, '0'))";
    $idN = fn(string $p, string $k) => "CASE WHEN $k IS NULL THEN NULL ELSE CONCAT('$p', LPAD($k, 4, '0')) END";
    $salin = function (string $sumber, string $tujuan, string $kolom, array $pilih, string $dari = '') use ($pdo) {
        if (!ada_tabel($sumber)) return;
        $pdo->exec("INSERT INTO $tujuan ($kolom) SELECT " . implode(', ', $pilih) . " FROM `$sumber` " . $dari);
    };
    $salin('akun_pengguna_lama', 'akun_pengguna', 'id_akun, nama_lengkap, username, password, role, status_aktif', [$id('AKN', 'id_akun'), 'nama_pengguna', 'username', 'kata_sandi_hash', 'role', 'status_akun']);
    $salin('supplier_lama', 'supplier', 'id_supplier, nama_supplier, no_telepon, alamat', [$id('SUP', 'id_supplier'), 'nama_supplier', 'nomor_telepon', 'alamat']);
    $salin('produk_lama', 'produk', 'id_produk, kode_produk, nama_produk, kategori, satuan, harga_jual, batas_minimum_stok', [$id('PRD', 'id_produk'), "CONCAT('SKU', LPAD(id_produk, 4, '0'))", 'nama_produk', "'Umum'", 'satuan', 'harga_jual', 'batas_stok_minimum']);
    $salin('batch_persediaan_lama', 'persediaan', 'id_persediaan, id_produk, nomor_batch, tanggal_kadaluwarsa, stok_tersedia, status_retur', [$id('PSD', 'id_batch'), $id('PRD', 'id_produk'), "COALESCE(nomor_batch, CONCAT('B', LPAD(id_batch, 4, '0')))", 'tanggal_kedaluwarsa', 'jumlah_stok', "REPLACE(status_retur, ' ', '')"]);
    // restok dan detail restok: versi paling lama menyimpan batch langsung pada tabel restock
    $salin('restock_lama', 'restok', 'id_restok, id_supplier, id_akun, nomor_nota, tanggal_restok, total_biaya', [$id('RST', 'id_restock'), $id('SUP', 'id_supplier'), $id('AKN', 'id_akun'), 'LEFT(nomor_nota, 25)', 'tanggal_restock', '0']);
    $kolomDetail = 'id_detail_restok, id_restok, id_produk, nomor_batch, tanggal_kadaluwarsa, jumlah_masuk, harga_beli';
    if (ada_kolom('restock_lama', 'id_batch')) {
        $salin('restock_lama', 'detail_restok', $kolomDetail, [$id('DRS', 'r.id_restock'), $id('RST', 'r.id_restock'), $id('PRD', 'b.id_produk'), "COALESCE(b.nomor_batch, CONCAT('B', LPAD(b.id_batch, 4, '0')))", 'b.tanggal_kedaluwarsa', 'r.jumlah_stok', '0'], 'r JOIN batch_persediaan_lama b ON b.id_batch = r.id_batch');
    } else {
        $salin('detail_restock_lama', 'detail_restok', $kolomDetail, [$id('DRS', 'd.id_detail_restock'), $id('RST', 'd.id_restock'), $id('PRD', 'b.id_produk'), "COALESCE(b.nomor_batch, CONCAT('B', LPAD(b.id_batch, 4, '0')))", 'b.tanggal_kedaluwarsa', 'd.jumlah_stok', '0'], 'd JOIN batch_persediaan_lama b ON b.id_batch = d.id_batch');
    }
    $salin('repack_lama', 'repack', 'id_repack, id_akun, id_persediaan_asal, id_persediaan_hasil, tanggal_repack, jumlah_asal, jumlah_hasil, keterangan', [$id('RPK', 'id_repack'), $id('AKN', 'id_akun'), $id('PSD', 'id_batch_induk'), $id('PSD', 'id_batch'), 'DATE(tanggal_repack)', 'jumlah_induk_digunakan', 'jumlah_stok', 'NULL']);
    $salin('penjualan_lama', 'penjualan', 'id_penjualan, id_akun, nomor_struk, tanggal_transaksi, total_harga, nominal_bayar, kembalian, metode_bayar', [$id('PNJ', 'id_penjualan'), $id('AKN', 'id_akun'), 'nomor_transaksi', 'tanggal_penjualan', 'total_penjualan', 'total_penjualan', '0', "REPLACE(metode_pembayaran, ' ', '')"]);
    $salin('detail_penjualan_lama', 'detail_penjualan', 'id_detail_penjualan, id_penjualan, id_persediaan, jumlah, harga_satuan, subtotal, diskon', [$id('DPJ', 'id_detail'), $id('PNJ', 'id_penjualan'), $id('PSD', 'id_batch'), 'jumlah', 'harga_jual_satuan', 'subtotal', 'diskon']);
    $salin('barang_rusak_lama', 'barang_rusak', 'id_barang_rusak, id_persediaan, id_akun, tanggal_rusak, jumlah_rusak, alasan_kerusakan, keterangan, nilai_kerugian', [$id('RSK', 'id_barang_rusak'), $id('PSD', 'id_batch'), $id('AKN', 'id_akun'), 'tanggal_kerusakan', 'jumlah_rusak', 'jenis_kerusakan', 'keterangan', 'nilai_kerugian']);
    $salin('barang_kedaluwarsa_lama', 'barang_kadaluwarsa', 'id_kadaluwarsa, id_akun, id_persediaan, tanggal_catat, jumlah_kadaluwarsa, jenis_penanganan, status_penanganan, harga_satuan, nilai_kerugian, tanggal_rugi, keterangan',
        [$id('KDL', 'id_kedaluwarsa'), $id('AKN', 'id_akun'), $id('PSD', 'id_batch'), 'tanggal_pencatatan', 'jumlah_kedaluwarsa', "CASE WHEN id_supplier IS NULL THEN 'NoRetur' ELSE 'BisaRetur' END",
         "CASE WHEN id_supplier IS NULL THEN 'Dihapuskan' WHEN status_tindak_lanjut = 'Diretur' THEN 'DalamRetur' ELSE 'MenungguRetur' END", 'ROUND(nilai_kerugian / jumlah_kadaluwarsa)', 'IF(id_supplier IS NULL, nilai_kerugian, 0)', 'IF(id_supplier IS NULL, DATE(tanggal_pencatatan), NULL)', 'keterangan']);
    $sumberRetur = ada_tabel('retur_supplier_lama') ? 'retur_supplier_lama' : 'retur_produk_lama';
    if (ada_tabel($sumberRetur)) {
        $tgl = ada_kolom($sumberRetur, 'tanggal_pengajuan') ? 'tanggal_pengajuan' : 'NULL';
        $salin($sumberRetur, 'retur', 'id_retur, id_persediaan, id_supplier, id_akun, id_kadaluwarsa, tanggal_catat, tanggal_retur, jumlah_retur, status_retur, keterangan',
            [$id('RTR', 'id_retur'), $id('PSD', 'id_batch'), ada_kolom($sumberRetur, 'id_supplier') ? $idN('SUP', 'id_supplier') : 'NULL', ada_kolom($sumberRetur, 'id_akun') ? $idN('AKN', 'id_akun') : 'NULL',
             ada_kolom($sumberRetur, 'id_kedaluwarsa') ? $idN('KDL', 'id_kedaluwarsa') : 'NULL', "COALESCE(DATE($tgl), CURDATE())", "CASE WHEN status_proses_retur = 'Selesai' THEN COALESCE(DATE($tgl), CURDATE()) END", 'jumlah_retur',
             "CASE WHEN status_proses_retur = 'Selesai' THEN 'Selesai' ELSE 'Diajukan' END", ada_kolom($sumberRetur, 'alasan_retur') ? 'alasan_retur' : 'NULL']);
    }
    $salin('pengeluaran_operasional_lama', 'pengeluaran_operasional', 'id_pengeluaran, id_pengaju, id_penyetuju, tanggal_pengajuan, keperluan, nominal, bukti_pengeluaran, status_persetujuan, tanggal_keputusan, catatan_pemilik',
        [$id('PGL', 'id_pengeluaran'), $id('AKN', 'id_akun_pengaju'), $idN('AKN', 'id_akun_pemutus'), 'tanggal_pengajuan', "LEFT(CONCAT(kategori_pengeluaran, ' - ', deskripsi), 150)", 'nominal', 'CAST(bukti_pengeluaran AS BINARY)', 'status_persetujuan', 'tanggal_keputusan', 'NULL']);

    foreach ($lama as $t) $pdo->exec("DROP TABLE IF EXISTS `{$t}_lama`");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    foreach (array_merge(glob(cfg()['paths']['sesi'] . '/sess_*') ?: [], glob(cfg()['paths']['sesi'] . '/*.json') ?: []) as $f) @unlink($f);   // sesi lama memakai ID angka
    echo "Migrasi selesai.\n";
}

// Produk tanpa riwayat restok tetap dapat dibuka dan dilengkapi oleh pemilik.
function migrasi_produk_batch(bool $versiAngka): void {
    $db = pdo();
    if (!ada_kolom('produk', 'id_supplier')) {
        $db->exec("ALTER TABLE produk ADD id_supplier VARCHAR(20) NULL,
            ADD ketentuan_retur ENUM('BisaRetur','NoRetur') NOT NULL DEFAULT 'BisaRetur',
            ADD CONSTRAINT fk_produk_supplier FOREIGN KEY (id_supplier) REFERENCES supplier(id_supplier)");
    }
    $lama = ada_kolom('supplier', 'ketentuan_retur');
    if ($versiAngka || $lama || !ada_kolom('persediaan', 'batas_retur')) {
        $db->exec("UPDATE produk p SET p.id_supplier = (
            SELECT r.id_supplier FROM detail_restok d JOIN restok r ON r.id_restok=d.id_restok
            WHERE d.id_produk=p.id_produk ORDER BY r.tanggal_restok DESC, r.id_restok DESC LIMIT 1
        ) WHERE p.id_supplier IS NULL");
    }
    if ($lama) {
        $db->exec("UPDATE produk p JOIN supplier s ON p.id_supplier=s.id_supplier SET p.ketentuan_retur=s.ketentuan_retur");
        $db->exec("ALTER TABLE supplier DROP COLUMN ketentuan_retur");
    }
    if (!ada_kolom('persediaan', 'batas_retur')) {
        $db->exec("ALTER TABLE persediaan ADD tanggal_masuk DATE NULL, ADD batas_retur DATE NULL,
            ADD tanggal_rugi DATE NULL, ADD harga_rugi INT NULL");
        $db->exec("UPDATE persediaan b JOIN detail_restok d ON d.id_produk=b.id_produk AND d.nomor_batch=b.nomor_batch
            JOIN restok r ON r.id_restok=d.id_restok SET b.tanggal_masuk=DATE(r.tanggal_restok)");
    }
    if (!ada_kolom('retur', 'tanggal_gagal')) {
        // Retur lama yang ditolak sudah dikembalikan ke stok atau bisa diajukan ulang.
        $db->exec("ALTER TABLE retur ADD tanggal_gagal DATE NULL, ADD nilai_kerugian BIGINT NOT NULL DEFAULT 0");
    }
    if (!ada_kolom('barang_rusak', 'tanggal_rugi'))
        $db->exec("ALTER TABLE barang_rusak ADD tanggal_rugi DATE NULL, MODIFY nilai_kerugian BIGINT NOT NULL");
    if (!ada_kolom('barang_kadaluwarsa', 'harga_satuan')) {
        $db->exec("ALTER TABLE barang_kadaluwarsa ADD harga_satuan INT NOT NULL DEFAULT 0,
            ADD tanggal_rugi DATE NULL, MODIFY nilai_kerugian BIGINT NOT NULL");
    }
    $db->exec("UPDATE barang_kadaluwarsa SET harga_satuan=ROUND(nilai_kerugian/jumlah_kadaluwarsa),
        tanggal_rugi=IF(status_penanganan='Dihapuskan',DATE(tanggal_catat),NULL),
        nilai_kerugian=IF(status_penanganan='Dihapuskan',nilai_kerugian,0)
        WHERE harga_satuan=0 AND nilai_kerugian>0");
}

$c = cfg()['db'];
if (!$c['dsn']) {   // MySQL: buat basis data bila belum ada, lalu tabel
    if ($c['lokal'] && !cfg()['cloud']) {
        $awal = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $awal->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $c['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }
    pdo(); // MySQL terkelola sudah menyediakan nama database.
    $versiAngka = ada_kolom('akun_pengguna', 'kata_sandi_hash') || ada_tabel('akun_pengguna_lama');
    migrasi_skema_lama();
    buat_tabel();
    migrasi_produk_batch($versiAngka);
    if ($c['lokal'] && !cfg()['cloud'] && (int) q('SELECT COUNT(*) AS n FROM produk')->fetch()['n'] === 0) {
        jalankan_sql(cfg()['paths']['sql'] . DIRECTORY_SEPARATOR . 'data_awal.sql');
        echo "Produk contoh dibuat.\n";
    }
}   // (pada mode pengujian SQLite, tabel disiapkan oleh skrip pengujian)

if ((int) q('SELECT COUNT(*) AS n FROM akun_pengguna')->fetch()['n'] === 0) {
    if (cfg()['cloud'] || !$c['lokal']) periksa_sandi_awal();
    foreach (cfg()['accounts'] as $a) {
        q("INSERT INTO akun_pengguna (id_akun, nama_lengkap, username, password, role, status_aktif) VALUES (?, ?, ?, ?, ?, 'Aktif')",
            [id_baru('akun_pengguna', 'id_akun', 'AKN'), $a['nama_lengkap'], $a['username'], hash_sandi($a['password']), $a['role']]);
    }
    echo 'Akun awal dibuat: ' . implode(', ', array_map(fn($a) => "{$a['username']} ({$a['role']})", cfg()['accounts'])) . "\n";
}
$masih = [];
foreach (cfg()['accounts'] as $a) {
    $akun = q('SELECT password, status_aktif FROM akun_pengguna WHERE username = ?', [$a['username']])->fetch();
    if ($akun && $akun['status_aktif'] === 'Aktif' && !str_starts_with($akun['password'], 'scrypt$') && cek_sandi('12345', $akun['password'])) $masih[] = $a['username'];
}
if ($masih) echo 'PERINGATAN: akun ' . implode(', ', $masih) . " masih memakai kata sandi bawaan. Ganti lewat menu Kelola Akun.\n";
