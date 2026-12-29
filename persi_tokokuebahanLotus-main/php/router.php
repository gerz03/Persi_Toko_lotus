<?php
// Router halaman HTML/PHP. Dijalankan dengan: php -S localhost:3000 -t frontend php/router.php
// Sub proses: 1.1 Login, 1.2 Akun, 2.1 Produk, 2.2 Supplier, 3.1-3.7 Operasional, 4.1 Laporan.
declare(strict_types=1);
require __DIR__ . '/lib.php';
require __DIR__ . '/aksi.php';
require __DIR__ . '/web.php';
require __DIR__ . '/halaman.php';

set_exception_handler(function (Throwable $e) {
    error_log('PHP: ' . $e->getMessage());
    if ($e instanceof Tolak) { http_response_code($e->kode); halaman_galat('Permintaan ditolak', $e->getMessage()); }
    http_response_code(500);
    halaman_galat('Terjadi kesalahan', $e instanceof PDOException ? 'Basis data MySQL belum dapat dihubungi atau terjadi kesalahan data.' : 'Terjadi kesalahan pada server.');
});

$metode = $_SERVER['REQUEST_METHOD'];
$path = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';

// Berkas statis (hanya CSS di folder frontend)
if (PHP_SAPI === 'cli-server' && preg_match('~^/css/[a-zA-Z0-9_-]+\.css$~D', $path) && is_file(cfg()['paths']['frontend'] . $path)) return false;
if ($metode === 'HEAD') $metode = 'GET';
if ($metode !== 'GET' && $metode !== 'POST') { http_response_code(405); exit; }

if (cfg()['cloud'] && ($metode === 'POST' || !empty($_COOKIE[COOKIE]))) {
    try {
        periksa_db_cloud();
        q('SELECT 1 FROM sesi_lotus LIMIT 0');
    } catch (Throwable $e) {
        error_log('Lotus MySQL: ' . $e->getMessage());
        http_response_code(503);
        header('Cache-Control: no-store');
        halaman_galat('Layanan belum tersedia', 'Koneksi atau tabel MySQL belum siap. Hubungi pengelola toko.');
    }
}
$sesi = sesi_ambil();
if ($path === '/login') { if ($sesi) alihkan('/'); halaman_login(); }
if (!$sesi) alihkan('/login');
if ($path === '/keluar' && $metode === 'POST') { periksa_csrf(); sesi_hapus(); alihkan('/login'); }
// Periksa hak akses sebelum sinkronisasi atau perubahan keranjang.
if ($path === '/penjualan' && $metode === 'POST' && $sesi['role'] !== 'Kasir') {
    http_response_code(403);
    halaman_galat('Akses ditolak', 'Hanya kasir yang dapat memasukkan atau membayar transaksi.');
}
if (in_array($path, ['/arsip', '/laporan'], true)) butuh_peran($sesi, true);

$halaman = [
    '/' => 'halaman_ringkasan', '/akun' => 'halaman_akun', '/produk' => 'halaman_produk', '/supplier' => 'halaman_supplier',
    '/penjualan' => 'halaman_penjualan', '/struk' => 'halaman_struk', '/arsip' => 'halaman_arsip', '/persediaan' => 'halaman_persediaan',
    '/repack' => 'halaman_repack', '/barang-rusak' => 'halaman_rusak', '/kadaluwarsa' => 'halaman_kadaluwarsa', '/retur' => 'halaman_retur',
    '/pengeluaran' => 'halaman_pengeluaran', '/bukti' => 'halaman_bukti', '/laporan' => 'halaman_laporan',
];
if (!isset($halaman[$path])) { http_response_code(404); halaman_galat('Halaman tidak ditemukan', 'Alamat yang dibuka tidak tersedia.'); }
$GLOBALS['LAMA'] = $_SESSION['lama'] ?? [];
if ($path !== '/laporan' && $path !== '/bukti') sinkron_kerugian();
$halaman[$path]($sesi);
