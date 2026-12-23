<?php
// Tampilan HTML (HTML Output) dan pembantu formulir (HTML Form Input): tata letak, lencana, tabel, pesan, CSRF.
declare(strict_types=1);

function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function rupiah($n): string { return 'Rp ' . number_format((int) $n, 0, ',', '.'); }
function tgl($s): string {
    $s = (string) $s;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) return '-';
    return "$m[3]/$m[2]/$m[1]";
}
function tgl_jam($s): string { $s = (string) $s; return tgl($s) . (strlen($s) > 10 ? ' ' . substr($s, 11, 5) : ''); }
function ikon(string $n): string { return '<i class="fi fi-rr-' . e($n) . '" aria-hidden="true"></i>'; }
function lencana(string $teks, string $jenis = ''): string { return '<span class="badge ' . e($jenis) . '">' . e($teks) . '</span>'; }
function jenis_status(string $s): string {
    return match ($s) {
        'Aman', 'Aktif', 'Disetujui', 'Selesai', 'SelesaiRetur', 'Normal', 'BisaRetur', 'Tunai' => '',
        'Menipis', 'Menunggu', 'MenungguRetur', 'Diajukan', 'ProsesRetur', 'DalamRetur' => 'warn',
        'Habis', 'Ditolak', 'Nonaktif' => 'danger',
        'NoRetur', 'Dihapuskan' => 'neutral',
        default => 'info',
    };
}
function teks_status(string $s): string {
    return ['MenungguRetur' => 'Menunggu retur', 'DalamRetur' => 'Dalam retur', 'SelesaiRetur' => 'Selesai retur', 'ProsesRetur' => 'Proses retur', 'BisaRetur' => 'Bisa retur', 'NoRetur' => 'Non-retur', 'TransferBank' => 'Transfer bank'][$s] ?? $s;
}
function status_lencana(string $s): string { return lencana(teks_status($s), jenis_status($s)); }

function alihkan(string $url): never { header('Location: ' . $url); exit; }
function flash(string $jenis, string $pesan): void { sesi_mulai(); $_SESSION['flash'] = [$jenis, $pesan]; }
function simpan_isian(): void {
    sesi_mulai();
    $isian = array_map(fn($v) => is_string($v) ? $v : '', $_POST);
    unset($isian['_t'], $isian['kata_sandi']);
    if (is_array($_POST['produk'] ?? null)) {
        $isian['produk'] = array_map(fn($row) => is_array($row) ? array_filter($row, 'is_string') : [], array_values($_POST['produk']));
    }
    $_SESSION['lama'] = $isian;
}
function v(string $n, string $baku = ''): string { return e($GLOBALS['LAMA'][$n] ?? $baku); }
function pilih(string $n, string $nilai, string $baku = ''): string { return ($GLOBALS['LAMA'][$n] ?? $baku) === $nilai ? ' selected' : ''; }

function csrf(): string { sesi_mulai(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function f_csrf(): string { return '<input type="hidden" name="_t" value="' . e(csrf()) . '">'; }
function periksa_csrf(): void {
    sesi_mulai();
    $t = $_POST['_t'] ?? '';
    if (!is_string($t) || $t === '' || !hash_equals((string) ($_SESSION['csrf'] ?? ''), $t)) { http_response_code(400); halaman_galat('Permintaan tidak valid', 'Formulir sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.'); }
}
// Menjalankan aksi formulir: sukses -> pesan + alihkan; Tolak -> pesan galat, isian disimpan, kembali ke halaman asal
function aksi(string $kembali, callable $fn): never {
    periksa_csrf();
    try { $pesan = $fn(); flash('ok', (string) $pesan); alihkan($GLOBALS['ALIH'] ?? $kembali); }
    catch (Tolak $t) { simpan_isian(); flash('galat', $t->getMessage()); alihkan($kembali); }
}
function form_awal(string $aksi_url, string $kelas = 'form-grid', bool $berkas = false): string {
    return '<form method="post" action="' . e($aksi_url) . '" class="' . e($kelas) . '"' . ($berkas ? ' enctype="multipart/form-data"' : '') . '>' . f_csrf();
}
function f_isian(string $label, string $nama, string $nilai = '', string $tipe = 'text', string $extra = '', bool $penuh = false, string $bantuan = ''): string {
    return '<div class="field' . ($penuh ? ' full' : '') . '"><label for="f-' . e($nama) . '">' . e($label) . '</label><input id="f-' . e($nama) . '" name="' . e($nama) . '" type="' . e($tipe) . '" value="' . e($nilai) . '" ' . $extra . '>' . ($bantuan ? '<span class="field-help">' . e($bantuan) . '</span>' : '') . '</div>';
}
function f_pilih(string $label, string $nama, array $opsi, string $terpilih = '', bool $penuh = false, string $extra = '', string $bantuan = ''): string {
    $o = '';
    foreach ($opsi as $k => $t) $o .= '<option value="' . e($k) . '"' . ((string) $k === $terpilih ? ' selected' : '') . '>' . e($t) . '</option>';
    return '<div class="field' . ($penuh ? ' full' : '') . '"><label for="f-' . e($nama) . '">' . e($label) . '</label><select id="f-' . e($nama) . '" name="' . e($nama) . '" ' . $extra . '>' . $o . '</select>' . ($bantuan ? '<span class="field-help">' . e($bantuan) . '</span>' : '') . '</div>';
}
function f_teks(string $label, string $nama, string $nilai = '', string $extra = '', string $bantuan = ''): string {
    return '<div class="field full"><label for="f-' . e($nama) . '">' . e($label) . '</label><textarea id="f-' . e($nama) . '" name="' . e($nama) . '" ' . $extra . '>' . e($nilai) . '</textarea>' . ($bantuan ? '<span class="field-help">' . e($bantuan) . '</span>' : '') . '</div>';
}
function tombol(string $teks, string $gaya = 'primary', string $ikon = '', string $extra = ''): string {
    return '<button class="btn btn-' . e($gaya) . '" type="submit" ' . $extra . '>' . ($ikon ? ikon($ikon) : '') . e($teks) . '</button>';
}
function tombol_kecil(string $teks, string $gaya = 'light', string $extra = ''): string { return '<button class="btn btn-' . e($gaya) . ' btn-sm" type="submit" ' . $extra . '>' . e($teks) . '</button>'; }
function judul_halaman(string $judul, string $sub, string $aksi = ''): string {
    return '<div class="page-heading"><div><div class="eyebrow">Toko Bahan Kue Lotus Palembang</div><h1>' . e($judul) . '</h1><p class="subheading">' . e($sub) . '</p></div><div class="heading-actions">' . $aksi . '</div></div>';
}
function kartu(string $judul, string $sub, string $isi, string $kanan = ''): string {
    return '<section class="card panel"><div class="panel-head"><div><h2 class="panel-title">' . e($judul) . '</h2>' . ($sub !== '' ? '<p class="panel-subtitle">' . e($sub) . '</p>' : '') . '</div>' . $kanan . '</div>' . $isi . '</section>';
}
function form_atas(string $isi, bool $buka = false): string {
    $buka = $buka || (!empty($GLOBALS['LAMA']) && !isset($GLOBALS['LAMA']['aksi'])) || get_nilai('ubah') !== '';
    return '<details class="form-atas" ' . ($buka ? 'open' : '') . '><summary class="btn btn-primary">'
        . '<span class="buka">+ Tambah Data</span><span class="tutup">Tutup formulir</span></summary>' . $isi . '</details>';
}
function kartu_stat(string $label, string $nilai, string $catatan, string $ikon): string {
    return '<div class="card stat-card"><div class="stat-top"><span>' . e($label) . '</span><span class="stat-icon">' . ikon($ikon) . '</span></div><div class="stat-value">' . e($nilai) . '</div><div class="stat-note">' . e($catatan) . '</div></div>';
}
// Tabel dari baris data. $kolom: [judul => fn(baris): string HTML]
function tabel(array $kolom, array $baris, string $kosong = 'Belum ada data.'): string {
    if (!$baris) return '<div class="empty-note">' . e($kosong) . '</div>';
    $h = '<div class="table-wrap"><table><thead><tr>';
    foreach ($kolom as $j => $_) $h .= '<th>' . e($j) . '</th>';
    $h .= '</tr></thead><tbody>';
    foreach ($baris as $r) { $h .= '<tr>'; foreach ($kolom as $fn) $h .= '<td>' . $fn($r) . '</td>'; $h .= '</tr>'; }
    return $h . '</tbody></table></div>';
}
function form_kecil(string $url, array $tersembunyi, string $tombol): string {
    $h = '<form method="post" action="' . e($url) . '" class="inline-form">' . f_csrf();
    foreach ($tersembunyi as $k => $nilai) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($nilai) . '">';
    return $h . $tombol . '</form>';
}

function menu_navigasi(string $peran): array {
    $semua = [
        ['/', 'Ringkasan', 'home', false], ['/penjualan', 'Transaksi Penjualan', 'shopping-cart', false],
        ['/produk', 'Data Produk', 'box-open', true], ['/supplier', 'Data Supplier', 'truck-side', true],
        ['/persediaan', 'Persediaan & Stok', 'boxes', false], ['/repack', 'Repack', 'package', true],
        ['/barang-rusak', 'Barang Rusak', 'broken-image', true], ['/kadaluwarsa', 'Barang Kadaluwarsa', 'calendar-clock', true],
        ['/retur', 'Retur Supplier', 'undo', true], ['/pengeluaran', 'Pengeluaran', 'wallet', false],
        ['/laporan', 'Laporan Toko', 'chart-histogram', true], ['/arsip', 'Arsip Penjualan', 'archive', true], ['/akun', 'Kelola Akun', 'user-gear', true],
    ];
    return array_values(array_filter($semua, fn($m) => !$m[3] || $peran === 'Pemilik'));
}
function halaman_awal(string $judul, string $aktif, array $sesi): void {
    unset($_SESSION['lama']);
    $flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    $inisial = strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', $sesi['nama_pengguna']) ?: 'U', 0, 2));
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#173d32"><title>' . e($judul) . ' — Lotus Operasional Toko</title>'
        . '<link rel="stylesheet" href="https://cdn-uicons.flaticon.com/2.6.0/uicons-regular-rounded/css/uicons-regular-rounded.css"><link rel="stylesheet" href="/css/style.css"><link rel="stylesheet" href="/css/ui.css"><link rel="stylesheet" href="/css/web.css"></head><body><div class="app"><aside class="sidebar"><div class="brand"><div class="brand-mark">L</div><div><div class="brand-name">Lotus</div><div class="brand-sub">Bahan Kue · Palembang</div></div></div><input class="pilih-menu" type="checkbox" id="pilih-menu"><label for="pilih-menu" class="nav-label">Menu utama</label><nav class="nav-list" aria-label="Navigasi utama">';
    foreach (menu_navigasi($sesi['role']) as [$url, $nama, $ik]) echo '<a class="nav-item' . ($url === $aktif ? ' active' : '') . '" href="' . e($url) . '"><span class="nav-icon">' . ikon($ik) . '</span>' . e($nama) . '</a>';
    echo '</nav><div class="sidebar-bottom"><div class="user-mini"><div class="avatar">' . e($inisial) . '</div><div><strong>' . e($sesi['nama_pengguna']) . '</strong><small>' . ($sesi['role'] === 'Pemilik' ? 'Pemilik Toko' : 'Kasir') . '</small></div></div>'
        . '</div><small class="credit">Ikon oleh <a href="https://www.flaticon.com/uicons" target="_blank" rel="noopener">Flaticon UIcons</a></small></aside>'
        . '<main><header class="topbar"><div class="crumb">Lotus / <b>' . e($judul) . '</b></div>'
        . '<form method="post" action="/keluar" class="logout-form">' . f_csrf() . '<button class="btn btn-light btn-sm" type="submit">' . ikon('sign-out-alt') . 'Keluar</button></form></header><div class="content">';
    if ($flash) echo '<div class="notice flash ' . ($flash[0] === 'ok' ? 'sukses' : 'warn') . '" role="alert">' . ikon($flash[0] === 'ok' ? 'check-circle' : 'exclamation') . '<span>' . e($flash[1]) . '</span></div>';
}
function halaman_akhir(): void { echo '</div></main></div></body></html>'; }
function halaman_galat(string $judul, string $pesan): never {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($judul) . '</title><link rel="stylesheet" href="/css/style.css"><link rel="stylesheet" href="/css/ui.css"><link rel="stylesheet" href="/css/web.css"></head><body class="login-page"><main class="login-card"><h1>' . e($judul) . '</h1><p class="subheading">' . e($pesan) . '</p><a class="btn btn-primary" href="/">Kembali ke beranda</a></main></body></html>';
    exit;
}
