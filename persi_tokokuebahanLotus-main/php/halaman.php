<?php
// Halaman-halaman HTML sub proses 1.1 - 4.1. Setiap halaman: GET menampilkan (HTML Output), POST memproses formulir (HTML Form Input) lalu dialihkan.
declare(strict_types=1);

function butuh_peran(array $s, bool $hanyaPemilik): void {
    if ($hanyaPemilik && $s['role'] !== 'Pemilik') {
        http_response_code(403);
        halaman_galat('Akses ditolak', 'Halaman ini hanya dapat dibuka oleh Pemilik Toko.');
    }
}
function post_nilai(string $k): string { $v = $_POST[$k] ?? ''; return is_string($v) ? $v : ''; }
function get_nilai(string $k): string { $v = $_GET[$k] ?? ''; return is_string($v) ? trim($v) : ''; }
function opsi_produk(): array { $o = ['' => '— pilih produk —']; foreach (q('SELECT id_produk, kode_produk, nama_produk FROM produk ORDER BY nama_produk')->fetchAll() as $p) $o[$p['id_produk']] = $p['nama_produk'] . ' (' . $p['kode_produk'] . ')'; return $o; }
function opsi_supplier(string $kosong = '— pilih supplier —'): array { $o = ['' => $kosong]; foreach (q('SELECT id_supplier, nama_supplier FROM supplier ORDER BY nama_supplier')->fetchAll() as $s) $o[$s['id_supplier']] = $s['nama_supplier']; return $o; }
function opsi_batch(string $kondisi = 'b.stok_tersedia > 0', array $p = []): array {
    $o = ['' => '— pilih batch —'];
    foreach (q("SELECT b.id_persediaan, b.nomor_batch, pr.nama_produk, b.stok_tersedia, b.tanggal_kadaluwarsa FROM persediaan b JOIN produk pr ON pr.id_produk = b.id_produk WHERE $kondisi ORDER BY pr.nama_produk, (b.tanggal_kadaluwarsa IS NULL), b.tanggal_kadaluwarsa, b.id_persediaan", $p)->fetchAll() as $b)
        $o[$b['id_persediaan']] = $b['nama_produk'] . ' · ' . $b['nomor_batch'] . ' · stok ' . $b['stok_tersedia'] . ($b['tanggal_kadaluwarsa'] ? ' · exp ' . tgl($b['tanggal_kadaluwarsa']) : '');
    return $o;
}

// ================= 1.1 Login =================
function halaman_login(): void {
    $pesan = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = mb_strtolower(trim(post_nilai('username'))); $sandi = post_nilai('kata_sandi');
        $ip = klien_ip();
        if ($username === '' || $sandi === '' || mb_strlen($username) > 50 || mb_strlen($sandi) > 200) $pesan = 'Username dan kata sandi wajib diisi.';
        elseif (terblokir($ip, $username)) { http_response_code(429); $pesan = 'Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.'; }
        else {
            $akun = q('SELECT * FROM akun_pengguna WHERE username = ? LIMIT 1', [$username])->fetch() ?: null;
            $cocok = cek_sandi($sandi, $akun ? $akun['password'] : HASH_PALSU);
            if (!$akun || !$cocok || (cfg()['cloud'] && $sandi === '12345')) { catat_gagal($ip, $username); http_response_code(401); $pesan = 'Username atau kata sandi salah.'; }
            elseif ($akun['status_aktif'] !== 'Aktif') { http_response_code(403); $pesan = 'Akun tidak aktif. Hubungi Pemilik Toko.'; }
            else {
                reset_gagal($ip, $username);
                if (str_starts_with($akun['password'], 'scrypt$')) q('UPDATE akun_pengguna SET password = ? WHERE id_akun = ?', [hash_sandi($sandi), $akun['id_akun']]);
                sesi_buat(q('SELECT * FROM akun_pengguna WHERE id_akun = ?', [$akun['id_akun']])->fetch());
                alihkan('/');
            }
        }
    }
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#173d32"><title>Masuk — Lotus Operasional Toko</title><link rel="stylesheet" href="https://cdn-uicons.flaticon.com/2.6.0/uicons-regular-rounded/css/uicons-regular-rounded.css"><link rel="stylesheet" href="/css/style.css"><link rel="stylesheet" href="/css/ui.css"><link rel="stylesheet" href="/css/web.css"></head><body class="login-page"><main class="login-card"><div class="brand login-brand"><div class="brand-mark">L</div><div><div class="brand-name">Lotus</div><div class="brand-sub">Bahan Kue · Palembang</div></div></div><h1>Masuk</h1><p class="subheading">Gunakan akun Pemilik Toko atau Kasir untuk membuka sistem operasional.</p>'
        . '<form method="post" action="/login"><div class="field"><label for="username">Username</label><input id="username" name="username" value="' . e(mb_strtolower(trim(post_nilai('username')))) . '" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus></div>'
        . '<div class="field"><label for="kata-sandi">Kata sandi</label><input id="kata-sandi" name="kata_sandi" type="password" autocomplete="current-password" required></div>'
        . ($pesan ? '<div class="notice warn" role="alert">' . e($pesan) . '</div>' : '') . '<button class="btn btn-primary login-submit" type="submit">Masuk</button></form></main></body></html>';
    exit;
}

function label_jual(array $b): string {
    return match ($b['status_jual']) {
        'Habis' => lencana('Habis', 'neutral'),
        'Normal' => lencana('Boleh dijual'),
        'Prioritas' => lencana('Boleh dijual · Prioritaskan', 'warn'),
        default => lencana('Tidak boleh dijual', 'danger') . '<small class="product-meta">' . e($b['status_jual']) . '</small>'
    };
}
function tindakan_batch(array $b, bool $pemilik): string {
    if ($b['status_jual'] === 'Prioritas') return 'Jual lebih dahulu jika layak.';
    if ($b['status_jual'] === 'Dalam retur') return 'Tunggu hasil retur.';
    if ($b['tanggal_rugi'] || $b['ketentuan_retur'] === 'NoRetur')
        return 'Pisahkan barang. Kerugian sudah dihitung.' . ($pemilik ? ' <a href="/kadaluwarsa?batch=' . e($b['id_persediaan']) . '">Catat penanganan</a>' : '');
    $sup = $pemilik && !empty($b['nama_supplier']) ? $b : null;
    return 'Segera hubungi ' . ($sup ? e($sup['nama_supplier'] . ' · ' . $sup['no_telepon']) : 'supplier')
        . ' untuk retur.' . ($pemilik ? ' <a href="/retur?batch=' . e($b['id_persediaan']) . '">Ajukan retur</a>' : '');
}
function panel_peringatan(array $w, bool $pemilik): string {
    $baris = array_merge($w['kadaluwarsa'], $w['prioritas'],
        array_filter($w['dalam_retur'], fn($b) => $b['status_jual'] === 'Dalam retur'));
    if (!$baris) return '';
    return '<div class="peringatan-batch">' . kartu('Peringatan per batch', 'Non-retur diprioritaskan sejak H-6 bulan. Penjualan berhenti mulai H-3 bulan.', tabel([
        'Produk' => fn($b) => '<b>' . e($b['nama_produk']) . '</b><small class="product-meta">' . teks_status($b['ketentuan_retur']) . '</small>',
        'Batch' => fn($b) => e($b['nomor_batch']), 'Stok' => fn($b) => e($b['stok_tersedia']),
        'Kedaluwarsa' => fn($b) => e(tgl($b['tanggal_kadaluwarsa'])),
        'Status jual' => 'label_jual', 'Tindakan' => fn($b) => '<div class="tindakan">' . tindakan_batch($b, $pemilik) . '</div>'
    ], $baris)) . '</div>';
}
function kolom_batas(array $b, bool $pemilik): string {
    if ($b['ketentuan_retur'] !== 'BisaRetur') return '—';
    $tanggal = tgl($b['batas_retur']);
    if (!$pemilik || $b['tanggal_rugi']) return $tanggal;
    return '<details class="batas-retur"><summary>' . ($b['batas_retur'] ? $tanggal . ' · Ubah' : 'Atur batas') . '</summary>'
        . form_awal('/persediaan', 'inline-form')
        . '<input type="hidden" name="aksi" value="batas"><input type="hidden" name="id_batch" value="' . e($b['id_persediaan']) . '">'
        . '<input type="date" aria-label="Batas retur ' . e($b['nomor_batch']) . '" name="batas_retur" value="' . e($b['batas_retur']) . '">'
        . tombol_kecil('Simpan', 'primary') . '</form><small class="product-meta">Kosongkan untuk menunggu konfirmasi.</small></details>';
}
function tabel_batch(array $baris, bool $pemilik = false): string {
    return tabel(['Produk' => fn($b) => '<b>' . e($b['nama_produk']) . '</b>',
        'Batch' => fn($b) => e($b['nomor_batch']), 'Stok fisik' => fn($b) => e($b['stok_tersedia'] . ' ' . $b['satuan']),
        'Kedaluwarsa' => fn($b) => tgl($b['tanggal_kadaluwarsa']), 'Batas retur' => fn($b) => kolom_batas($b, $pemilik),
        'Status retur' => fn($b) => status_lencana($b['status_retur']), 'Status jual' => 'label_jual'
    ], $baris, 'Belum ada persediaan.');
}

// ================= Ringkasan =================
function halaman_ringkasan(array $s): void {
    $pemilik = $s['role'] === 'Pemilik'; $r = ringkasan_hari(); $w = peringatan($pemilik);
    halaman_awal('Ringkasan', '/', $s);
    echo judul_halaman('Ringkasan', 'Halo, ' . $s['nama_pengguna'] . '. Ini kondisi toko hari ini.');
    echo '<div class="grid stats">' . kartu_stat('Penjualan hari ini', rupiah($r['penjualan']), $r['transaksi'] . ' transaksi', 'shopping-cart')
        . kartu_stat('Produk perlu restock', (string) count($w['restock']), $pemilik ? 'stok menipis atau habis' : 'dilihat oleh Pemilik Toko', 'boxes')
        . kartu_stat('Batch dalam retur', (string) count($w['dalam_retur']), 'tidak dijual sampai selesai', 'undo')
        . kartu_stat('Pengeluaran menunggu', (string) $r['menunggu'], 'menunggu keputusan Pemilik', 'wallet') . '</div>';
    echo panel_peringatan($w, $pemilik);
    echo kartu('Pengingat restock', 'Produk yang stoknya di bawah atau sama dengan batas minimum', $pemilik
        ? tabel(['Produk' => fn($x) => e($x['nama_produk']), 'Stok' => fn($x) => e($x['stok']), 'Minimum' => fn($x) => e($x['batas_minimum_stok']), 'Status' => fn($x) => status_lencana($x['status_stok'])], $w['restock'], 'Semua stok aman.')
        : '<div class="empty-note">Pengingat restock ditampilkan untuk Pemilik Toko.</div>');
    halaman_akhir();
}

// ================= 1.2 Mengelola Akun =================
function halaman_akun(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = post_nilai('id_akun');
        aksi($id !== '' ? '/akun?ubah=' . urlencode($id) : '/akun', function () use ($id) {
            if ($id === '') { akun_tambah($_POST); return 'Akun baru berhasil ditambahkan.'; }
            akun_ubah($id, $_POST); return 'Data akun berhasil diperbarui.';
        });
    }
    $ubah = get_nilai('ubah') !== '' ? akun_cari(get_nilai('ubah')) : null; $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Kelola Akun', '/akun', $s);
    echo judul_halaman('Kelola Akun', 'Tambah, ubah, dan nonaktifkan akun Kasir atau Pemilik Toko.');
    $a = $ubah ?: ['id_akun' => '', 'nama_pengguna' => '', 'username' => '', 'role' => 'Kasir', 'status_akun' => 'Aktif'];
    echo form_atas(kartu($ubah ? 'Ubah akun' : 'Tambah akun', $ubah ? $a['username'] : 'Kata sandi minimal 8 karakter', form_awal('/akun', 'form-grid')
        . '<input type="hidden" name="id_akun" value="' . e($a['id_akun']) . '">' . f_isian('Nama lengkap', 'nama_pengguna', $L['nama_pengguna'] ?? $a['nama_pengguna'], 'text', 'required maxlength="100"', true)
        . f_isian('Username', 'username', $L['username'] ?? $a['username'], 'text', $ubah ? 'disabled' : 'required maxlength="50" autocapitalize="none"', true)
        . f_isian($ubah ? 'Kata sandi baru (kosongkan bila tidak diganti)' : 'Kata sandi', 'kata_sandi', '', 'password', ($ubah ? '' : 'required ') . 'minlength="8" autocomplete="new-password"', true)
        . f_pilih('Role', 'role', ['Kasir' => 'Kasir', 'Pemilik' => 'Pemilik Toko'], $L['role'] ?? $a['role']) . f_pilih('Status', 'status_akun', ['Aktif' => 'Aktif', 'Nonaktif' => 'Nonaktif'], $L['status_akun'] ?? $a['status_akun'])
        . '<div class="field full">' . tombol($ubah ? 'Simpan perubahan' : 'Tambah akun', 'primary', 'check') . ($ubah ? ' <a class="btn btn-light" href="/akun">Batal</a>' : '') . '</div></form>'), get_nilai('tambah') === '1');
    echo kartu('Daftar akun', count(akun_daftar()) . ' akun terdaftar', tabel([
        'Nama' => fn($a) => '<b>' . e($a['nama_pengguna']) . '</b><small class="product-meta">' . e($a['id_akun']) . '</small>', 'Username' => fn($a) => e($a['username']), 'Role' => fn($a) => lencana($a['role'], $a['role'] === 'Pemilik' ? 'info' : 'neutral'),
        'Status' => fn($a) => status_lencana($a['status_akun']), '' => fn($a) => '<a class="btn btn-light btn-sm" href="/akun?ubah=' . e(urlencode($a['id_akun'])) . '">Ubah</a>'], akun_daftar()));
    halaman_akhir();
}

// ================= 2.1 Mengelola Data Produk =================
function bidang_produk(array $p, array $kategori, ?int $i = null): string {
    $nama = fn($k) => $i === null ? $k : "produk[$i][$k]";
    $nilai = fn($k, $baku = '') => (string) ($p[$k] ?? $baku);
    return f_isian('Nama produk', $nama('nama_produk'), $nilai('nama_produk'), 'text', $i === null ? 'readonly' : 'required maxlength="100"')
        . f_pilih('Kategori', $nama('kategori'), ['' => 'Pilih kategori'] + $kategori, $nilai('kategori'), false, 'required')
        . f_isian('Satuan', $nama('satuan'), $nilai('satuan'), 'text', 'required maxlength="30" placeholder="kg, pak, pcs"')
        . f_isian('Harga jual (Rp)', $nama('harga_jual'), $nilai('harga_jual'), 'number', 'required min="1" max="1000000000"')
        . f_isian('Batas minimum stok', $nama('batas_stok_minimum'), $nilai('batas_stok_minimum', '10'), 'number', 'required min="0" max="1000000"')
        . f_pilih('Ketentuan retur', $nama('ketentuan_retur'), ['' => 'Pilih ketentuan', 'BisaRetur' => 'Retur', 'NoRetur' => 'Non-retur'], $nilai('ketentuan_retur'), false, 'required')
        . f_isian('Kode produk', $nama('kode_produk'), $nilai('kode_produk'), 'text', 'maxlength="20" placeholder="Otomatis jika kosong"')
        . ($i === null ? '' :
            f_isian('Stok awal (opsional)', $nama('stok_awal'), $nilai('stok_awal'), 'number', 'min="0" max="1000000"')
            . f_isian('Kedaluwarsa stok awal', $nama('tanggal_kedaluwarsa'), $nilai('tanggal_kedaluwarsa'), 'date')
            . f_isian('Batas retur / KDL Warehouse', $nama('batas_retur'), $nilai('batas_retur'), 'date', '', false, 'Opsional untuk batch yang bisa diretur.'));
}

function halaman_produk(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = post_nilai('id_produk');
        aksi($id !== '' ? '/produk?ubah=' . urlencode($id) : '/produk', function () use ($id) {
            $GLOBALS['ALIH'] = '/produk';
            if ($id !== '') { produk_ubah($id, $_POST); return 'Data produk berhasil diperbarui.'; }
            $baris = $_POST['produk'] ?? [];
            if (!is_array($baris) || count($baris) !== (int) post_nilai('jumlah_baris') || !isset($_POST['akhir']))
                tolak(400, 'Isian tidak lengkap. Periksa jumlah baris sebelum menyimpan.');
            if (isset($_POST['tambah_baris']) || isset($_POST['hapus_baris'])) {
                if (isset($_POST['hapus_baris'])) unset($baris[(int) post_nilai('hapus_baris')]);
                else {
                    $maks = (int) ini_get('max_input_vars');
                    if ($maks > 0 && (count($baris)+1)*10+6 > $maks) tolak(400, 'Batas formulir tercapai. Simpan daftar ini sebelum menambah produk lagi.');
                    $baris[] = [];
                }
                $_POST['produk'] = array_values($baris) ?: [[]];
                simpan_isian();
                alihkan('/produk#produk-' . (count($_POST['produk'])-1));
            }
            $jumlah = produk_tambah_banyak(post_nilai('id_supplier'), $baris);
            return "$jumlah produk berhasil disimpan.";
        });
    }
    $ubah = get_nilai('ubah') !== '' ? produk_cari(get_nilai('ubah')) : null;
    $L = $GLOBALS['LAMA'] ?? [];
    $supplier = opsi_supplier();
    $kategori = kategori_produk();
    halaman_awal('Data Produk', '/produk', $s);
    echo judul_halaman('Data Produk', 'Daftarkan satu atau beberapa produk dari supplier yang sama.');
    $form = form_awal('/produk') . f_pilih('Supplier', 'id_supplier', $supplier, $L['id_supplier'] ?? $ubah['id_supplier'] ?? '', true, 'required');
    if ($ubah) {
        $form .= '<input type="hidden" name="id_produk" value="' . e($ubah['id_produk']) . '">'
            . bidang_produk($L + $ubah, $kategori);
    } else {
        $baris = $L['produk'] ?? [[]];
        $form .= '<input type="hidden" name="jumlah_baris" value="' . count($baris) . '">';
        foreach ($baris as $i => $p) {
            $form .= '<fieldset class="baris-produk form-grid" id="produk-' . $i . '"><legend>Produk ' . ($i+1) . '</legend>'
                . bidang_produk($p, $kategori, $i)
                . (count($baris) > 1 ? tombol_kecil('Hapus baris', 'light', 'formnovalidate name="hapus_baris" value="' . $i . '"') : '') . '</fieldset>';
        }
        $form .= '<input type="hidden" name="akhir" value="1">';
    }
    $form .= '<div class="aksi-form">' . tombol($ubah ? 'Simpan perubahan' : 'Simpan semua produk', 'primary', 'check')
        . ($ubah ? '' : tombol('+ Tambah baris', 'light', '', 'name="tambah_baris" value="1" formnovalidate'))
        . '<a class="btn btn-light" href="/produk">Batal</a></div></form>';
    echo form_atas(kartu($ubah ? 'Ubah produk' : 'Tambah produk', 'Stok awal setiap produk menjadi satu batch.', count($supplier) > 1 ? $form :
        '<a class="btn btn-light" href="/supplier?tambah=1">Daftarkan supplier terlebih dahulu</a>'), (bool)$ubah);
    echo kartu('Daftar produk', '', tabel([
        'Produk' => fn($x) => '<b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . e($x['kode_produk']) . ' · ' . e($x['kategori']) . '</small>',
        'Supplier' => fn($x) => e($supplier[$x['id_supplier']] ?? 'Belum diisi'),
        'Retur' => fn($x) => status_lencana($x['ketentuan_retur']),
        'Harga jual' => fn($x) => rupiah($x['harga_jual']) . ' / ' . e($x['satuan']),
        'Stok fisik' => fn($x) => e($x['stok']), 'Minimum' => fn($x) => e($x['batas_stok_minimum']),
        'Status' => fn($x) => status_lencana(status_stok((int) $x['stok'], (int) $x['batas_stok_minimum'])),
        '' => fn($x) => '<a class="btn btn-light btn-sm" href="/produk?ubah=' . e(urlencode($x['id_produk'])) . '">Ubah</a>'], produk_daftar()));
    halaman_akhir();
}

// ================= 2.2 Mengelola Data Supplier =================
function halaman_supplier(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = post_nilai('id_supplier');
        aksi($id !== '' ? '/supplier?ubah=' . urlencode($id) : '/supplier', function () use ($id) {
            if ($id === '') { supplier_tambah($_POST); return 'Supplier baru berhasil ditambahkan.'; }
            supplier_ubah($id, $_POST); return 'Data supplier berhasil diperbarui.';
        });
    }
    $ubah = get_nilai('ubah') !== '' ? supplier_cari(get_nilai('ubah')) : null; $L = $GLOBALS['LAMA'] ?? [];
    $p = $ubah ?: ['id_supplier' => '', 'nama_supplier' => '', 'nomor_telepon' => '', 'alamat' => ''];
    halaman_awal('Data Supplier', '/supplier', $s);
    echo judul_halaman('Data Supplier', 'Kelola nama, nomor telepon, dan alamat pemasok.');
    echo form_atas(kartu($ubah ? 'Ubah supplier' : 'Tambah supplier', '', form_awal('/supplier') . '<input type="hidden" name="id_supplier" value="' . e($p['id_supplier']) . '">'
        . f_isian('Nama supplier', 'nama_supplier', $L['nama_supplier'] ?? $p['nama_supplier'], 'text', 'required maxlength="100"', true) . f_isian('Nomor telepon', 'nomor_telepon', $L['nomor_telepon'] ?? $p['nomor_telepon'], 'tel', 'required maxlength="20"')
        . f_teks('Alamat', 'alamat', $L['alamat'] ?? $p['alamat'], 'required maxlength="255"')
        . '<div class="field full">' . tombol($ubah ? 'Simpan perubahan' : 'Tambah supplier', 'primary', 'check') . ($ubah ? ' <a class="btn btn-light" href="/supplier">Batal</a>' : '') . '</div></form>'), get_nilai('tambah') === '1');
    echo kartu('Daftar supplier', '', tabel([
        'Supplier' => fn($x) => '<b>' . e($x['nama_supplier']) . '</b>', 'Telepon' => fn($x) => e($x['nomor_telepon']), 'Alamat' => fn($x) => e($x['alamat']),
        '' => fn($x) => '<a class="btn btn-light btn-sm" href="/supplier?ubah=' . e(urlencode($x['id_supplier'])) . '">Ubah</a>'], supplier_daftar()));
    halaman_akhir();
}

// ================= 3.1 Transaksi Penjualan =================
function tabel_nota(array $nota, bool $arsip = false): string {
    $url = fn($t) => '/struk?no=' . rawurlencode($t['nomor_struk']) . ($arsip ? '&amp;asal=arsip' : '');
    $kolom = [
        'Nomor nota' => fn($t) => '<a class="nomor-nota" href="' . $url($t) . '">' . e($t['nomor_struk']) . '</a>',
        'Waktu transaksi' => fn($t) => e(($arsip ? tgl($t['tanggal_transaksi']) . ' · ' : '') . substr($t['tanggal_transaksi'], 11, 8)) . ' WIB',
        'Nama kasir' => fn($t) => e($t['nama_lengkap']),
    ];
    if ($arsip) {
        $kolom['Barang'] = fn($t) => e($t['barang'] ?? '—');
        $kolom['Pembayaran'] = fn($t) => e(teks_status($t['metode_bayar']));
    }
    $kolom['Total transaksi'] = fn($t) => rupiah($t['total_harga']);
    if ($arsip) $kolom[''] = fn($t) => '<a class="btn btn-light btn-sm" href="' . $url($t) . '">Lihat Detail</a>';
    return tabel($kolom, $nota, $arsip ? 'Tidak ada transaksi yang cocok.' : 'Belum ada transaksi hari ini.');
}
function transaksi_harian(): string {
    $nota = daftar_nota(false);
    return '<div id="transaksi-hari-ini">' . kartu('Transaksi hari ini', tgl(hari_ini()) . ' WIB · ' . count($nota) . ' transaksi',
        tabel_nota($nota)) . '</div>';
}

function halaman_penjualan(array $s): void {
    if ($s['role'] !== 'Kasir') {
        butuh_peran($s, true);
        header('Refresh: 30');
        halaman_awal('Transaksi Penjualan', '/penjualan', $s);
        echo judul_halaman('Transaksi Penjualan', 'Transaksi kasir hari ini diperbarui setiap 30 detik.',
            '<a class="btn btn-light" href="/arsip">' . ikon('archive') . 'Arsip Penjualan</a>');
        echo transaksi_harian();
        halaman_akhir();
        return;
    }
    sesi_mulai();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') aksi('/penjualan', function () use ($s) {
        $keranjang = $_SESSION['keranjang'] ?? []; $a = post_nilai('aksi'); $id = id_valid(post_nilai('id_produk'));
        if (in_array($a, ['tambah','ubah','hapus','kosongkan'], true)) unset($_SESSION['token_bayar']);
        if ($a === 'tambah' || $a === 'ubah') {
            $jml = bulat(post_nilai('jumlah'), $a === 'ubah' ? 0 : 1, 100000); if ($jml === null || $id === null) tolak(400, 'Jumlah harus bilangan bulat lebih dari 0.');
            $stok = stok_jual()[$id] ?? tolak(404, 'Produk tidak ditemukan.');
            $baru = $a === 'tambah' ? ($keranjang[$id] ?? 0) + $jml : $jml;
            if ($baru > (int) $stok['stok']) tolak(409, 'Stok ' . $stok['nama_produk'] . ' tidak mencukupi (tersedia ' . $stok['stok'] . ').');
            if ($baru === 0) unset($keranjang[$id]); else $keranjang[$id] = $baru;
            $_SESSION['keranjang'] = $keranjang;
            $cari = post_nilai('cari');
            $target = post_nilai('target');
            $target = (in_array($target, ['#input-transaksi', '#ringkasan-tagihan'], true) || preg_match('/^#produk-[A-Za-z0-9]+$/', $target))
                ? $target : ($a === 'tambah' ? '#input-transaksi' : '#ringkasan-tagihan');
            $GLOBALS['ALIH'] = '/penjualan' . ($cari !== '' ? '?cari=' . rawurlencode($cari) : '') . $target;
            return $a === 'tambah' ? 'Produk ditambahkan ke keranjang.' : 'Keranjang diperbarui.';
        }
        if ($a === 'hapus' && $id !== null) { unset($keranjang[$id]); $_SESSION['keranjang'] = $keranjang; $cari = post_nilai('cari'); $GLOBALS['ALIH'] = '/penjualan' . ($cari !== '' ? '?cari=' . rawurlencode($cari) : '') . '#ringkasan-tagihan'; return 'Produk dihapus dari keranjang.'; }
        if ($a === 'kosongkan') { $_SESSION['keranjang'] = []; $cari = post_nilai('cari'); $GLOBALS['ALIH'] = '/penjualan' . ($cari !== '' ? '?cari=' . rawurlencode($cari) : '') . '#input-transaksi'; return 'Keranjang dikosongkan.'; }
        if ($a === 'bayar') {
            if (!isset($_SESSION['token_bayar']) || !hash_equals($_SESSION['token_bayar'], post_nilai('token_bayar')))
                tolak(409, 'Tagihan sudah diproses atau keranjang berubah. Periksa transaksi hari ini.');
            $r = jual($keranjang, post_nilai('metode_bayar'), post_nilai('nominal_bayar'), $s['id_akun']);
            unset($_SESSION['token_bayar']);
            $_SESSION['keranjang'] = []; $GLOBALS['ALIH'] = '/struk?no=' . urlencode($r['nomor_struk']);
            return 'Transaksi ' . $r['nomor_struk'] . ' berhasil disimpan.';
        }
        tolak(400, 'Aksi tidak dikenal.');
    });
    $kata = mb_strtolower(get_nilai('cari')); $stok = stok_jual(); $keranjang = $_SESSION['keranjang'] ?? []; $total = 0; $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Transaksi Penjualan', '/penjualan', $s);
    echo judul_halaman('Transaksi Penjualan', 'Pilih produk, atur jumlah, lalu selesaikan pembayaran dan cetak struk.',
        '<a class="btn btn-light" href="#transaksi-hari-ini">Transaksi hari ini</a>');
    $w = peringatan(false);
    $opsi = ['' => 'Pilih produk layak jual'];
    $prioritas = array_column($w['prioritas'], 'id_produk', 'id_produk');
    foreach ($stok as $p) {
        if (!$p['stok']) continue;
        $opsi[$p['id_produk']] = (isset($prioritas[$p['id_produk']]) ? 'Prioritas · ' : '')
            . $p['nama_produk'] . ' · stok ' . $p['stok'] . ' ' . $p['satuan'];
    }
    echo '<div id="input-transaksi">' . form_atas(kartu('Tambah ke keranjang', 'Batch layak jual yang paling cepat kedaluwarsa akan diambil lebih dahulu.',
        form_awal('/penjualan') . '<input type="hidden" name="aksi" value="tambah"><input type="hidden" name="target" value="#input-transaksi"><input type="hidden" name="cari" value="' . e(get_nilai('cari')) . '">'
        . f_pilih('Produk', 'id_produk', $opsi, $L['id_produk'] ?? '', false, 'required')
        . f_isian('Jumlah', 'jumlah', $L['jumlah'] ?? '1', 'number', 'required min="1" max="100000"')
        . '<div class="field full">' . tombol('Tambah ke keranjang') . '</div></form>'), ($L['aksi'] ?? '') === 'tambah') . '</div>';
    echo panel_peringatan($w, false);
    $baris = array_filter($stok, fn($x) => $kata === '' || str_contains(mb_strtolower($x['nama_produk'] . ' ' . $x['kode_produk']), $kata));
    echo '<div class="grid section-grid">' . kartu('Pilih produk belanja', 'Stok layak jual saja. Ambil batch dengan tanggal kedaluwarsa terdekat terlebih dahulu.',
        '<form method="get" action="/penjualan" class="toolbar"><div class="search"><input name="cari" value="' . e(get_nilai('cari')) . '" placeholder="Cari nama atau kode produk..." aria-label="Cari produk"></div>' . tombol('Cari', 'light', 'search') . '</form>'
        . tabel(['Produk' => fn($x) => '<span id="produk-' . e($x['id_produk']) . '"><b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . e($x['kode_produk']) . '</small></span>' . (isset($prioritas[$x['id_produk']]) ? lencana('Prioritas', 'warn') : ''), 'Harga' => fn($x) => rupiah($x['harga_jual']) . ' / ' . e($x['satuan']), 'Stok' => fn($x) => e($x['stok']),
            '' => fn($x) => (int) $x['stok'] > 0 ? '<form method="post" action="/penjualan" class="inline-form">' . f_csrf() . '<input type="hidden" name="aksi" value="tambah"><input type="hidden" name="id_produk" value="' . e($x['id_produk']) . '"><input type="hidden" name="target" value="#produk-' . e($x['id_produk']) . '"><input type="hidden" name="cari" value="' . e(get_nilai('cari')) . '"><input class="qty" type="number" name="jumlah" value="1" min="1" max="' . e($x['stok']) . '" aria-label="Jumlah"> ' . tombol_kecil('Tambah', 'primary') . '</form>' : lencana('Tidak tersedia', 'neutral')], $baris, 'Produk tidak ditemukan.'));
    $isi = '';
    if (!$keranjang) $isi = '<div class="empty-note">Belum ada produk dipilih.<br><small>Pilih produk di sebelah kiri untuk memulai.</small></div>';
    else {
        $tokenBayar = $_SESSION['token_bayar'] ??= bin2hex(random_bytes(16));
        $isi .= '<div class="table-wrap"><table><thead><tr><th>Produk</th><th>Jumlah</th><th>Subtotal</th></tr></thead><tbody>';
        foreach ($keranjang as $id => $jml) { $x = $stok[$id] ?? null; if (!$x) continue; $sub = $jml * (int) $x['harga_jual']; $total += $sub;
            $isi .= '<tr><td><b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . rupiah($x['harga_jual']) . '</small></td><td><form method="post" action="/penjualan" class="inline-form">' . f_csrf() . '<input type="hidden" name="aksi" value="ubah"><input type="hidden" name="id_produk" value="' . e($id) . '"><input type="hidden" name="target" value="#ringkasan-tagihan"><input type="hidden" name="cari" value="' . e(get_nilai('cari')) . '"><input class="qty" type="number" name="jumlah" value="' . e($jml) . '" min="0" aria-label="Jumlah"> ' . tombol_kecil('Ubah') . '</form></td><td>' . rupiah($sub) . '</td></tr>'; }
        $isi .= '</tbody></table></div><div class="receipt-rule"></div><div class="receipt-total"><span>Subtotal</span><b>' . rupiah($total) . '</b></div><div class="receipt-total"><span>Diskon</span><span>Rp 0</span></div><div class="receipt-total grand"><span>Total tagihan</span><span>' . rupiah($total) . '</span></div>'
            . form_awal('/penjualan', 'form-grid pay') . '<input type="hidden" name="aksi" value="bayar"><input type="hidden" name="token_bayar" value="' . e($tokenBayar) . '">' . f_pilih('Metode pembayaran', 'metode_bayar', ['Tunai' => 'Tunai', 'QRIS' => 'QRIS', 'TransferBank' => 'Transfer bank'], $L['metode_bayar'] ?? 'Tunai')
            . f_isian('Nominal dibayar (Rp)', 'nominal_bayar', $L['nominal_bayar'] ?? '', 'number', 'min="0" step="1" placeholder="' . e($total) . '"', false, 'Kosong = pas') . '<div class="field full">' . tombol('Selesaikan pembayaran', 'primary', 'check') . '</div></form>'
            . form_kecil('/penjualan', ['aksi' => 'kosongkan', 'cari' => get_nilai('cari')], tombol_kecil('Kosongkan keranjang', 'danger'));
    }
    echo '<div id="ringkasan-tagihan">' . kartu('Ringkasan tagihan', 'Transaksi baru · ' . nomor_struk_berikut(), $isi, lencana(count($keranjang) . ' item', 'info')) . '</div></div>';
    echo transaksi_harian();
    halaman_akhir();
}
function halaman_struk(array $s): void {
    $pemilik = $s['role'] === 'Pemilik';
    $t = struk_cari(get_nilai('no'), $pemilik);
    if (!$t) { http_response_code(404); halaman_galat('Nota tidak ditemukan', 'Nota tidak tersedia untuk akun ini.'); }
    $arsip = $pemilik && (get_nilai('asal') === 'arsip' || substr($t['tanggal_transaksi'],0,10) !== hari_ini());
    halaman_awal('Nota ' . $t['nomor_struk'], $arsip ? '/arsip' : '/penjualan', $s);
    $kembali = $arsip ? '<a class="btn btn-light" href="/arsip">Kembali ke arsip</a>'
        : '<a class="btn btn-light" href="/penjualan">' . ($pemilik ? 'Transaksi hari ini' : 'Transaksi baru') . '</a>';
    echo judul_halaman('Detail nota', 'Rincian produk dan pembayaran saat transaksi.', $kembali);
    echo '<div class="receipt"><div class="receipt-head"><h3>Toko Bahan Kue Lotus</h3><p>Palembang</p></div><div class="receipt-rule"></div><div class="receipt-meta">No. ' . e($t['nomor_struk']) . '<br>' . e(tgl_jam($t['tanggal_transaksi'])) . ' WIB · Kasir ' . e($t['nama_lengkap']) . '</div><div class="receipt-rule"></div>';
    foreach ($t['items'] as $i) echo '<div class="receipt-total"><span>' . e($i['nama_produk']) . ' × ' . e($i['jumlah']) . '<br><small>Harga satuan ' . rupiah($i['harga_satuan']) . ' · ' . e($i['nomor_batch']) . '</small></span><span><small>Subtotal</small><br>' . rupiah($i['subtotal']) . '</span></div>';
    echo '<div class="receipt-rule"></div><div class="receipt-total grand"><span>Total</span><span>' . rupiah($t['total_harga']) . '</span></div><div class="receipt-total"><span>Dibayar (' . e(teks_status($t['metode_bayar'])) . ')</span><span>' . rupiah($t['nominal_bayar']) . '</span></div><div class="receipt-total"><span>Kembalian</span><span>' . rupiah($t['kembalian']) . '</span></div></div>';
    halaman_akhir();
}
function halaman_arsip(array $s): void {
    butuh_peran($s, true);
    $nomor = get_nilai('cari');
    $bulan = get_nilai('bulan');
    $tahun = get_nilai('tahun');
    $dari = get_nilai('dari');
    $sampai = get_nilai('sampai');
    $opsi = ['' => 'Semua bulan', 1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $pesan = '';
    if ($bulan !== '' && !preg_match('/^(0?[1-9]|1[0-2])$/D', $bulan)) $pesan = 'Pilih bulan yang valid.';
    elseif ($tahun !== '' && !preg_match('/^[1-9][0-9]{3}$/D', $tahun)) $pesan = 'Gunakan empat angka untuk tahun.';
    elseif (($dari !== '' && !tanggal_valid($dari)) || ($sampai !== '' && !tanggal_valid($sampai))) $pesan = 'Tanggal tidak valid.';
    elseif ($dari !== '' && $sampai !== '' && $sampai < $dari) $pesan = 'Tanggal akhir harus sama dengan atau setelah tanggal awal.';
    elseif (mb_strlen($nomor) > 20) $pesan = 'Nomor nota maksimal 20 karakter.';

    $nota = $pesan ? [] : daftar_nota(true, $nomor, $dari ?: null, $sampai ?: null,
        $bulan === '' ? null : (int)$bulan, $tahun === '' ? null : (int)$tahun);
    halaman_awal('Arsip Penjualan', '/arsip', $s);
    echo judul_halaman('Arsip Penjualan', 'Telusuri seluruh riwayat penjualan. Semua filter yang diisi berlaku bersamaan.',
        '<a class="btn btn-light" href="/laporan">Laporan Toko</a>');
    $form = '<form method="get" action="/arsip" class="filter-arsip">'
        . f_isian('Nomor nota', 'cari', $nomor, 'search', 'maxlength="20" placeholder="TRX-0001"')
        . f_pilih('Bulan', 'bulan', $opsi, $bulan === '' ? '' : (string)(int)$bulan)
        . f_isian('Tahun', 'tahun', $tahun, 'number', 'min="1000" max="9999" placeholder="Semua tahun"')
        . f_isian('Dari tanggal', 'dari', $dari, 'date')
        . f_isian('Sampai tanggal', 'sampai', $sampai, 'date')
        . '<div class="aksi-filter">' . tombol('Cari', 'primary', 'search') . '<a class="btn btn-light" href="/arsip">Reset</a></div></form>';
    echo kartu('Riwayat transaksi', $pesan ? '' : count($nota) . ' transaksi',
        $form . ($pesan ? '<div class="notice warn" role="alert">' . e($pesan) . '</div>' : tabel_nota($nota, true)));
    halaman_akhir();
}

// ================= 3.2 Persediaan dan Stok =================
function halaman_persediaan(array $s): void {
    $pemilik = $s['role'] === 'Pemilik';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { butuh_peran($s, true); aksi('/persediaan', function () use ($s) {
        if (post_nilai('aksi') === 'batas') {
            ubah_batas_retur($_POST);
            return 'Batas retur batch diperbarui.';
        }
        $r = restok($_POST, $s['id_akun']); return 'Restok dicatat sebagai batch ' . $r['nomor_batch'] . '. Stok ' . $r['nama'] . ' sekarang ' . $r['stok'] . ' (' . $r['status_stok'] . ').'; }); }
    $L = $GLOBALS['LAMA'] ?? [];
    $kata = get_nilai('cari');
    $batch = persediaan_cari($kata, false, $pemilik);
    $w = peringatan($pemilik, $batch);
    halaman_awal('Persediaan & Stok', '/persediaan', $s);
    echo judul_halaman('Persediaan & Stok', 'Periksa kelayakan jual dan stok fisik masing-masing batch.');
    if ($pemilik) echo form_atas(kartu('Catat restok', 'Barang masuk dari supplier menjadi batch baru', form_awal('/persediaan', 'form-grid') . f_pilih('Supplier', 'id_supplier', opsi_supplier(), $L['id_supplier'] ?? '', true, 'required') . f_pilih('Produk', 'id_produk', opsi_produk(), $L['id_produk'] ?? '', true, 'required')
        . f_isian('Nomor nota', 'nomor_nota', $L['nomor_nota'] ?? '', 'text', 'required maxlength="25"') . f_isian('Jumlah masuk', 'jumlah_masuk', $L['jumlah_masuk'] ?? '', 'number', 'required min="1" step="1"')
        . f_isian('Harga beli satuan (Rp)', 'harga_beli', $L['harga_beli'] ?? '', 'number', 'min="0" step="1"') . f_isian('Tanggal kedaluwarsa', 'tanggal_kedaluwarsa', $L['tanggal_kedaluwarsa'] ?? '', 'date')
        . f_isian('Batas retur / KDL Warehouse', 'batas_retur', $L['batas_retur'] ?? '', 'date', '', true, 'Hari terakhir retur untuk batch ini. Kosongkan jika menunggu konfirmasi supplier.')
        . '<div class="field full">' . tombol('Simpan restok', 'primary', 'check') . '</div></form>'));
    echo '<form method="get" action="/persediaan" class="toolbar"><div class="search"><input name="cari" value="' . e($kata) . '" placeholder="Cari nama produk..." aria-label="Cari produk"></div>' . tombol('Cari', 'light', 'search') . '</form>';
    if ($pemilik && $w['restock']) echo '<div class="notice warn">Stok layak jual menipis atau habis · ' . e(implode(', ', array_column($w['restock'], 'nama_produk'))) . '</div>';
    $aktif = array_filter($batch, fn($b) => $b['stok_tersedia'] > 0);
    $boleh = count(array_filter($aktif, fn($b) => in_array($b['status_jual'], ['Normal', 'Prioritas'], true)));
    echo kartu('Status penjualan', 'Jumlah batch yang masih memiliki stok fisik.',
        '<div class="status-jual">' . lencana($boleh . ' boleh dijual') . lencana((count($aktif)-$boleh) . ' tidak boleh dijual', 'danger') . '</div>');
    echo panel_peringatan($w, $pemilik);
    echo '<div class="pemisah-stok">' . kartu('Stok per batch', 'Stok fisik termasuk barang yang diblokir. Setelah batas retur lewat, stok yang diblokir masuk kerugian.', tabel_batch($batch, $pemilik)) . '</div>';
    halaman_akhir();
}

// ================= 3.3 Repack =================
function halaman_repack(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') aksi('/repack', function () use ($s) { $r = repack($_POST, $s['id_akun']); return 'Repack selesai: batch ' . $r['nomor_batch'] . ' berisi ' . $r['hasil'] . ' kemasan ' . $r['nama'] . '.'; });
    $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Repack', '/repack', $s);
    echo judul_halaman('Repack', 'Ubah stok curah menjadi kemasan kecil. Hasil menjadi batch baru dengan kadaluwarsa batch asal.');
    echo form_atas(kartu('Catat repack', '', form_awal('/repack')
        . f_pilih('Pilih produk', 'id_produk', opsi_produk(), $L['id_produk'] ?? '', true, 'required', 'Pilih persediaan yang akan dikemas ulang.')
        . f_pilih('Batch asal (opsional)', 'id_batch_induk', opsi_batch('b.stok_tersedia > 0 AND ' . BOLEH_JUAL, [hari_ini()]), $L['id_batch_induk'] ?? '', true, '', 'Pilih batch produk tersebut atau kosongkan untuk memakai batch layak jual yang paling cepat kedaluwarsa dan stoknya cukup.')
        . f_isian('Jumlah asal dipakai', 'jumlah_induk_digunakan', $L['jumlah_induk_digunakan'] ?? '', 'number', 'required min="1"', false, 'Jumlah sebelum dikemas ulang, misalnya 2 kg tepung.')
        . f_isian('Jumlah hasil kemasan', 'jumlah_kemasan_dihasilkan', $L['jumlah_kemasan_dihasilkan'] ?? '', 'number', 'required min="1"', false, 'Jumlah kemasan yang dihasilkan, misalnya 8 bungkus.')
        . f_teks('Keterangan', 'keterangan', $L['keterangan'] ?? '', 'maxlength="255"', 'Catatan tambahan tentang proses repack, misalnya berat 250 g per bungkus.')
        . '<div class="field full">' . tombol('Simpan repack', 'primary', 'check') . '</div></form>'));
    echo kartu('Riwayat repack', '50 terakhir', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_repack'])), 'Produk' => fn($x) => e($x['nama_produk']), 'Batch asal' => fn($x) => e($x['batch_asal']), 'Dipakai' => fn($x) => e($x['jumlah_asal']), 'Batch hasil' => fn($x) => e($x['batch_hasil']), 'Hasil' => fn($x) => e($x['jumlah_hasil']), 'Keterangan' => fn($x) => e($x['keterangan'] ?? '-')], repack_daftar()));
    halaman_akhir();
}

// ================= 3.4 Barang Rusak =================
function halaman_rusak(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') aksi('/barang-rusak', function () use ($s) { $r = barang_rusak($_POST, $s['id_akun']); return $r['jumlah'] . ' ' . $r['nama'] . ' dicatat rusak. Kerugian ' . rupiah($r['nilai']) . '.'; });
    $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Barang Rusak', '/barang-rusak', $s);
    echo judul_halaman('Barang Rusak', 'Catat barang rusak. Stok batch berkurang dan nilai kerugian dihitung dari harga jual.');
    echo form_atas(kartu('Catat barang rusak', '', form_awal('/barang-rusak') . f_pilih('Batch', 'id_batch', opsi_batch(), $L['id_batch'] ?? '', true, 'required') . f_isian('Jumlah rusak', 'jumlah_rusak', $L['jumlah_rusak'] ?? '', 'number', 'required min="1" step="1"')
        . f_isian('Jenis kerusakan', 'jenis_kerusakan', $L['jenis_kerusakan'] ?? '', 'text', 'required maxlength="50" placeholder="Kemasan sobek, basah, pecah..."') . f_teks('Keterangan', 'keterangan', $L['keterangan'] ?? '', 'maxlength="255"') . '<div class="field full">' . tombol('Simpan', 'primary', 'check') . '</div></form>'));
    echo kartu('Riwayat barang rusak', '100 terakhir', tabel(['Tanggal' => fn($x) => e(tgl_jam($x['tanggal_rusak'])), 'Produk' => fn($x) => e($x['nama_produk']), 'Batch' => fn($x) => e($x['nomor_batch']), 'Jumlah' => fn($x) => e($x['jumlah_rusak']), 'Jenis kerusakan' => fn($x) => e($x['alasan_kerusakan']), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian'])], rusak_daftar()));
    halaman_akhir();
}

// ================= 3.5 Barang Kadaluwarsa =================
function halaman_kadaluwarsa(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') aksi('/kadaluwarsa', function () use ($s) { $r = kadaluwarsa_catat($_POST, $s['id_akun']); return $r['jumlah'] . ' ' . $r['nama'] . ' dipisahkan. ' . ($r['nilai'] ? 'Kerugian ' . rupiah($r['nilai']) . '.' : 'Segera hubungi supplier untuk retur.'); });
    $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Barang Kadaluwarsa', '/kadaluwarsa', $s);
    echo judul_halaman('Penanganan kedaluwarsa', 'Mulai H-3 bulan, pisahkan stok dari rak penjualan. Tanggal kedaluwarsa tetap mengikuti batch.');
    $w = peringatan(true);
    echo form_atas(kartu('Catat penanganan', 'Stok non-retur dan batch yang melewati batas retur sudah masuk kerugian saat diblokir.', form_awal('/kadaluwarsa')
        . f_pilih('Produk dan batch', 'id_batch', opsi_batch('b.stok_tersedia > 0 AND ' . H3 . ' <= ?', [hari_ini()]), $L['id_batch'] ?? get_nilai('batch'), true, 'required')
        . f_isian('Jumlah dipisahkan', 'jumlah_kadaluwarsa', $L['jumlah_kadaluwarsa'] ?? '', 'number', 'required min="1"')
        . f_pilih('Penanganan', 'gagal', ['0' => 'Ikuti ketentuan produk', '1' => 'Supplier memastikan retur gagal · catat rugi'], $L['gagal'] ?? '0')
        . f_teks('Keterangan', 'keterangan', $L['keterangan'] ?? '', 'maxlength="255"')
        . '<div class="field full">' . tombol('Simpan penanganan', 'primary', 'check') . '</div></form>'), get_nilai('batch') !== '');
    echo panel_peringatan($w, true);
    echo kartu('Riwayat penanganan', 'Kerugian akibat penolakan supplier tercantum di Retur Supplier.', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_catat'])), 'Produk' => fn($x) => '<b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . e($x['nomor_batch']) . ' · ' . e($x['nama_supplier'] ?? 'tanpa supplier') . '</small>', 'Jumlah' => fn($x) => e($x['jumlah_kadaluwarsa']), 'Rugi langsung' => fn($x) => rupiah($x['nilai_kerugian']), 'Penanganan' => fn($x) => status_lencana($x['jenis_penanganan']) . ' ' . status_lencana($x['status_penanganan']),
        '' => fn($x) => $x['sisa_retur'] > 0 ? '<a class="btn btn-light btn-sm" href="/retur?kdl=' . e(urlencode($x['id_kadaluwarsa'])) . '">Ajukan retur</a>' : ''], kadaluwarsa_daftar()));
    halaman_akhir();
}

// ================= 3.6 Retur Supplier =================
function halaman_retur(array $s): void {
    butuh_peran($s, true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post_nilai('aksi') === 'status') aksi('/retur', function () { retur_ubah_status(post_nilai('id_retur'), post_nilai('status_retur')); return 'Status retur diperbarui.'; });
        $tujuanRetur = post_nilai('id_kadaluwarsa') !== ''
            ? '?kdl=' . urlencode(post_nilai('id_kadaluwarsa'))
            : (post_nilai('id_batch') !== '' ? '?batch=' . urlencode(post_nilai('id_batch')) : '');
        aksi('/retur' . $tujuanRetur, function () use ($s) { retur_catat($_POST, $s['id_akun']); return 'Retur supplier dicatat.'; });
    }
    $L = $GLOBALS['LAMA'] ?? []; $kdl = get_nilai('kdl'); $opsiK = ['' => '— retur dari batch (stok dikurangi) —'];
    $daftarKdl = kadaluwarsa_daftar();
    foreach ($daftarKdl as $k) if ($k['sisa_retur'] > 0) $opsiK[$k['id_kadaluwarsa']] = $k['nama_produk'] . ' · ' . $k['nomor_batch'] . ' · sisa ' . $k['sisa_retur'];
    $kdlPilih = $L['id_kadaluwarsa'] ?? $kdl;
    $batchPilih = $L['id_batch'] ?? get_nilai('batch');
    $idPersediaan = null;
    if ($kdlPilih !== '') {
        foreach ($daftarKdl as $k) if ($k['id_kadaluwarsa'] === $kdlPilih) { $idPersediaan = $k['id_persediaan']; break; }
    } elseif ($batchPilih !== '') {
        $idPersediaan = $batchPilih;
    }
    $supplier = $idPersediaan ? supplier_batch($idPersediaan) : null;
    $pilihan = '<form method="get" action="/retur" class="form-grid">'
        . f_pilih('Dari penanganan H-3 bulan', 'kdl', $opsiK, (string) $kdlPilih, true)
        . f_pilih('Atau batch', 'batch', opsi_batch('b.stok_tersedia > 0 AND ' . RETUR_TERSEDIA, [hari_ini()]), (string) $batchPilih, true)
        . '<div class="field full">' . tombol('Tampilkan supplier', 'light') . '</div></form>';
    $supplierInfo = $idPersediaan
        ? ($supplier
            ? '<div class="notice info">Supplier: <b>' . e($supplier['nama_supplier']) . '</b><br><small>Nama supplier ditentukan otomatis dari asal batch dan tidak dapat diubah pada retur ini.</small></div>'
            : '<div class="notice danger" role="alert">Supplier asal barang belum dapat ditentukan. Lengkapi atau periksa data produk/riwayat restok terlebih dahulu.</div>')
        : '<div class="notice neutral">Pilih penanganan atau batch untuk menampilkan supplier otomatis.</div>';
    $postRetur = '';
    if ($idPersediaan && $supplier) {
        $postRetur = form_awal('/retur') . '<input type="hidden" name="id_kadaluwarsa" value="' . e((string) $kdlPilih) . '">'
            . '<input type="hidden" name="id_batch" value="' . e($kdlPilih === '' ? (string) $batchPilih : '') . '">'
            . f_isian('Jumlah retur', 'jumlah_retur', $L['jumlah_retur'] ?? '', 'number', 'required min="1" step="1"')
            . f_pilih('Status proses', 'status_retur', ['Diajukan' => 'Diajukan', 'ProsesRetur' => 'Proses retur', 'Selesai' => 'Selesai', 'Ditolak' => 'Gagal retur · catat rugi'], $L['status_retur'] ?? 'Diajukan')
            . f_teks('Alasan retur', 'keterangan', $L['keterangan'] ?? '', 'required maxlength="255"')
            . '<div class="field full">' . tombol('Simpan retur', 'primary', 'check') . '</div></form>';
    }
    halaman_awal('Retur Supplier', '/retur', $s);
    echo judul_halaman('Retur Supplier', 'Catat dan pantau pengembalian barang ke supplier.');
    echo form_atas(kartu('Catat retur', '', $pilihan . $supplierInfo . $postRetur), $kdl !== '' || get_nilai('batch') !== '');
    echo kartu('Daftar retur', 'Retur gagal masuk kerugian. Stok yang gagal diretur tetap dipisahkan.', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_catat'])), 'Produk' => fn($x) => '<b>' . e($x['nama_produk']) . '</b><small class="product-meta">' . e($x['nomor_batch']) . ' · ' . e($x['nama_supplier'] ?? '-') . '</small>', 'Jumlah' => fn($x) => e($x['jumlah_retur']), 'Batas retur' => fn($x) => tgl($x['batas_retur']), 'Alasan' => fn($x) => e($x['keterangan'] ?? '-'), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian']), 'Status' => fn($x) => status_lencana($x['status_retur']),
        '' => function ($x) { if (in_array($x['status_retur'], ['Selesai', 'Ditolak'], true)) return ''; $h = ''; foreach ($x['status_retur'] === 'Diajukan' ? ['ProsesRetur' => 'Proses', 'Selesai' => 'Selesai', 'Ditolak' => 'Gagal · catat rugi'] : ['Selesai' => 'Selesai', 'Ditolak' => 'Gagal · catat rugi'] as $st => $t) $h .= form_kecil('/retur', ['aksi' => 'status', 'id_retur' => $x['id_retur'], 'status_retur' => $st], tombol_kecil($t, $st === 'Ditolak' ? 'danger' : 'light')); return $h; }], retur_daftar()));
    halaman_akhir();
}

// ================= 3.7 Pengeluaran Operasional =================
function halaman_pengeluaran(array $s): void {
    $pemilik = $s['role'] === 'Pemilik';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post_nilai('aksi') === 'keputusan') { butuh_peran($s, true); aksi('/pengeluaran', function () use ($s) { pengeluaran_putuskan(post_nilai('id_pengeluaran'), post_nilai('keputusan'), post_nilai('catatan_pemilik'), $s['id_akun']); return 'Keputusan pengeluaran disimpan.'; }); }
        aksi('/pengeluaran', function () use ($s) { pengeluaran_ajukan($_POST, $_FILES['bukti'] ?? null, $s); return $s['role'] === 'Pemilik' ? 'Pengeluaran dicatat dan langsung disetujui.' : 'Pengajuan pengeluaran dikirim ke Pemilik Toko.'; });
    }
    $L = $GLOBALS['LAMA'] ?? [];
    halaman_awal('Pengeluaran', '/pengeluaran', $s);
    echo judul_halaman('Pengeluaran Operasional', $pemilik ? 'Setujui atau tolak pengajuan, dan catat pengeluaran toko.' : 'Ajukan pengeluaran. Pemilik Toko yang memutuskan.');
    echo form_atas(kartu($pemilik ? 'Catat pengeluaran' : 'Ajukan pengeluaran', 'Bukti berupa gambar JPG/PNG atau PDF, maksimal 2 MB', form_awal('/pengeluaran', 'form-grid', true) . f_isian('Kategori', 'kategori', $L['kategori'] ?? '', 'text', 'required maxlength="50" placeholder="Listrik, Plastik, Transport..."') . f_isian('Nominal (Rp)', 'nominal', $L['nominal'] ?? '', 'number', 'required min="1" step="1"')
        . f_isian('Deskripsi', 'deskripsi', $L['deskripsi'] ?? '', 'text', 'required maxlength="100"', true) . f_isian('Bukti pengeluaran', 'bukti', '', 'file', 'accept="image/jpeg,image/png,application/pdf"', true) . '<div class="field full">' . tombol($pemilik ? 'Simpan' : 'Kirim pengajuan', 'primary', 'check') . '</div></form>'));
    echo kartu('Daftar pengeluaran', $pemilik ? 'Semua pengajuan' : 'Pengajuan Anda', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_pengajuan'])), 'Keperluan' => fn($x) => e($x['keperluan']) . '<small class="product-meta">oleh ' . e($x['pengaju']) . ($x['catatan_pemilik'] ? ' · catatan: ' . e($x['catatan_pemilik']) : '') . '</small>', 'Nominal' => fn($x) => rupiah($x['nominal']), 'Bukti' => fn($x) => $x['ada_bukti'] ? '<a href="/bukti?id=' . e(urlencode($x['id_pengeluaran'])) . '" target="_blank" rel="noopener">Lihat</a>' : '-', 'Status' => fn($x) => status_lencana($x['status_persetujuan']),
        'Keputusan' => fn($x) => $pemilik && $x['status_persetujuan'] === 'Menunggu' ? '<form method="post" action="/pengeluaran" class="inline-form">' . f_csrf() . '<input type="hidden" name="aksi" value="keputusan"><input type="hidden" name="id_pengeluaran" value="' . e($x['id_pengeluaran']) . '"><input name="catatan_pemilik" maxlength="150" placeholder="Catatan" aria-label="Catatan"> <button class="btn btn-primary btn-sm" name="keputusan" value="Disetujui">Setujui</button> <button class="btn btn-danger btn-sm" name="keputusan" value="Ditolak">Tolak</button></form>' : ''], pengeluaran_daftar($pemilik ? null : $s['id_akun'])));
    halaman_akhir();
}
function halaman_bukti(array $s): never {
    $id = id_valid(get_nilai('id')); $r = $id ? q('SELECT id_pengaju, bukti_pengeluaran FROM pengeluaran_operasional WHERE id_pengeluaran = ?', [$id])->fetch() : null;
    if (!$r || $r['bukti_pengeluaran'] === null || ($s['role'] !== 'Pemilik' && $r['id_pengaju'] !== $s['id_akun'])) { http_response_code(404); halaman_galat('Bukti tidak ditemukan', 'Bukti pengeluaran tidak tersedia.'); }
    $d = is_resource($r['bukti_pengeluaran']) ? stream_get_contents($r['bukti_pengeluaran']) : (string) $r['bukti_pengeluaran'];
    $mime = jenis_bukti($d) ?? 'application/octet-stream';
    header('Content-Type: ' . $mime); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'"); header('Content-Disposition: inline; filename="bukti-' . $id . '"'); echo $d; exit;
}

// ================= 4.1 Laporan Toko =================
function halaman_laporan(array $s): void {
    butuh_peran($s, true);
    $dari = tanggal_valid(get_nilai('dari')) ?? date('Y-m-01'); $sampai = tanggal_valid(get_nilai('sampai')) ?? hari_ini();
    if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
    $r = laporan($dari, $sampai); $d = $r['daftar'];
    if ($sampai >= hari_ini() && get_nilai('jeda') !== '1') header('Refresh: 30');
    halaman_awal('Laporan Toko', '/laporan', $s);
    echo judul_halaman('Laporan Toko', 'Ringkasan penjualan, persediaan, retur, kadaluwarsa, barang rusak, dan pengeluaran per periode.', '<a class="btn btn-light" href="/arsip">' . ikon('archive') . 'Arsip Penjualan</a>');
    echo '<form method="get" action="/laporan" class="toolbar"><label>Dari <input type="date" name="dari" value="' . e($dari) . '"></label><label>Sampai <input type="date" name="sampai" value="' . e($sampai) . '"></label>' . '<label><input type="checkbox" name="jeda" value="1"' . (get_nilai('jeda') === '1' ? ' checked' : '') . '> Jeda pembaruan otomatis</label>' . tombol('Tampilkan', 'primary', 'search') . '</form>';
    echo '<div class="grid stats">' . kartu_stat('Penjualan', rupiah($r['penjualan']['total_penjualan']), $r['penjualan']['jumlah_transaksi'] . ' transaksi', 'shopping-cart') . kartu_stat('Stok total', (string) $r['persediaan']['total_stok'], $r['persediaan']['jumlah_batch'] . ' batch · ' . $r['persediaan']['produk_menipis'] . ' produk menipis', 'boxes')
        . kartu_stat('Total kerugian', rupiah($r['kerugian']['total']), $r['kerugian']['unit'] . ' unit', 'broken-image') . kartu_stat('Pengeluaran disetujui', rupiah($r['pengeluaran']['total_disetujui']), $r['pengeluaran']['menunggu'] . ' menunggu', 'wallet') . '</div>';
    echo kartu('Rincian kerugian', 'Berdasarkan harga jual. Laporan yang mencakup hari ini diperbarui setiap 30 detik kecuali dijeda.', tabel([
        'Tanggal' => fn($x) => tgl($x['tanggal']), 'Produk' => fn($x) => e($x['nama_produk']),
        'Batch' => fn($x) => e($x['nomor_batch']), 'Sumber' => fn($x) => e($x['sebab']),
        'Jumlah' => fn($x) => e($x['jumlah']), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian'])
    ], $d['kerugian'], 'Tidak ada kerugian pada periode ini.'));
    echo kartu('Persediaan saat ini', $r['persediaan']['batch_hampir_kadaluwarsa'] . ' batch mencapai H-3 bulan · ' . $r['persediaan']['batch_dalam_retur'] . ' dalam retur', tabel_batch($d['persediaan']));
    echo kartu('Retur supplier', $r['retur']['jumlah_retur'] . ' retur · ' . $r['retur']['unit_retur'] . ' unit', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_catat'])), 'Produk' => fn($x) => e($x['nama_produk']) . ' · ' . e($x['nomor_batch']), 'Supplier' => fn($x) => e($x['nama_supplier'] ?? '-'), 'Jumlah' => fn($x) => e($x['jumlah_retur']), 'Status' => fn($x) => status_lencana($x['status_retur'])], $d['retur'], 'Tidak ada retur pada periode ini.'));
    echo kartu('Penanganan kedaluwarsa', 'Menurut tanggal pencatatan. Retur gagal dirinci terpisah di atas.', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_catat'])), 'Produk' => fn($x) => e($x['nama_produk']) . ' · ' . e($x['nomor_batch']), 'Jumlah' => fn($x) => e($x['jumlah_kadaluwarsa']), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian']), 'Penanganan' => fn($x) => status_lencana($x['jenis_penanganan']) . ' ' . status_lencana($x['status_penanganan'])], $d['kadaluwarsa'], 'Tidak ada catatan pada periode ini.'));
    echo kartu('Barang rusak', rupiah($r['rusak']['total_kerugian']) . ' menurut tanggal pencatatan kerusakan', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_rusak'])), 'Produk' => fn($x) => e($x['nama_produk']), 'Jumlah' => fn($x) => e($x['jumlah_rusak']), 'Jenis' => fn($x) => e($x['alasan_kerusakan']), 'Kerugian' => fn($x) => rupiah($x['nilai_kerugian'])], $d['rusak'], 'Tidak ada catatan pada periode ini.'));
    echo kartu('Pengeluaran operasional', rupiah($r['pengeluaran']['total_disetujui']) . ' disetujui', tabel(['Tanggal' => fn($x) => e(tgl($x['tanggal_pengajuan'])), 'Keperluan' => fn($x) => e($x['keperluan']), 'Nominal' => fn($x) => rupiah($x['nominal']), 'Status' => fn($x) => status_lencana($x['status_persetujuan'])], $d['pengeluaran'], 'Tidak ada pengeluaran pada periode ini.'));
    halaman_akhir();
}
