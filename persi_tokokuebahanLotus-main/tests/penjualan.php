<?php
// php tests/penjualan.php — uji melalui HTTP dengan database dan sesi sementara.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('LOTUS_DB_DSN')) exit(1);
$uji = 'lotus_jual_' . bin2hex(random_bytes(8));
$folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $uji;
putenv("DB_NAME=$uji");
putenv("LOTUS_SESI_DIR=$folder");
$konfig = (require __DIR__ . '/../php/config.php')['db'];
$server = new PDO("mysql:host={$konfig['host']};port={$konfig['port']}", $konfig['user'], $konfig['password']);
$server->exec("CREATE DATABASE `$uji` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$proses = null;
register_shutdown_function(function () use (&$proses, $server, $uji, $folder) {
    if (is_resource($proses)) { proc_terminate($proses); proc_close($proses); }
    $server->exec("DROP DATABASE `$uji`");
    if (is_dir($folder)) {
        foreach (glob($folder . '/*') as $file) unlink($file);
        rmdir($folder);
    }
});
require __DIR__ . '/../php/init.php';
require __DIR__ . '/../php/aksi.php';

function cek(bool $ok, string $pesan): void {
    if (!$ok) throw new RuntimeException($pesan);
    echo "OK  $pesan\n";
}

$socket = stream_socket_server('tcp://127.0.0.1:0');
$alamat = stream_socket_get_name($socket, false);
fclose($socket);
$proses = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-S', $alamat, '-t', 'frontend', 'php/router.php'],
    [2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'a']], $pipes, dirname(__DIR__));
for ($i = 0; $i < 100; $i++) {
    if ($socket = @stream_socket_client("tcp://$alamat", $errno, $errstr, 0.1)) { fclose($socket); break; }
    usleep(50000);
}
function http(array &$akun, string $path, ?array $post = null, int $kode = 200): string {
    global $alamat;
    $ch = curl_init("http://$alamat$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true,
        CURLOPT_TIMEOUT=>10, CURLOPT_COOKIE=>$akun['cookie'] ?? '', CURLOPT_PROXY=>'']);
    if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post + ['_t'=>$akun['csrf'] ?? '']));
    $respons = curl_exec($ch);
    if ($respons === false) throw new RuntimeException(curl_error($ch));
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $header = substr($respons, 0, curl_getinfo($ch, CURLINFO_HEADER_SIZE));
    $html = substr($respons, strlen($header));
    if ($status !== $kode || preg_match('/Warning:|Fatal error:|Deprecated:|Notice:/', $html))
        throw new RuntimeException("$path HTTP $status (harus $kode) " . substr(strip_tags($html), 0, 400));
    if (preg_match('/Set-Cookie: (lotus_sid=[^;]+)/i', $header, $m)) $akun['cookie'] = $m[1];
    if (preg_match('/name="_t" value="([^"]+)"/', $html, $m)) $akun['csrf'] = $m[1];
    if (preg_match('/Location: ([^\r\n]+)/i', $header, $m)) return trim($m[1]);
    return $html;
}
function login_uji(int $i): array {
    $s = [];
    $a = cfg()['accounts'][$i];
    http($s, '/login', ['username'=>$a['username'],'kata_sandi'=>$a['password']], 302);
    $html = http($s, '/penjualan');
    cek(substr_count($html, 'action="/keluar"') === 1 && preg_match('~<header class="topbar">.*action="/keluar".*Keluar</button></form></header>~s', $html),
        "Satu tombol keluar di header {$a['role']}");
    return $s;
}
function periksa_logout(array $s): void {
    $lama = $s;
    http($s, '/keluar', ['_t'=>''], 400);
    cek(http($s, '/keluar', [], 302) === '/login' && http($lama, '/penjualan', null, 302) === '/login',
        'Logout memerlukan token, menutup sesi dan mengarahkan ke login');
}

$anonim = [];
for ($i = 0; $i < cfg()['login_max_failures']; $i++) {
    http($anonim, '/login', ['username'=>'uji-blokir', 'kata_sandi'=>'salah'], 401);
}
http($anonim, '/login', ['username'=>'uji-blokir', 'kata_sandi'=>'salah'], 429);
cek(true, 'Pembatas login berlaku lintas permintaan');
$pemilik = login_uji(0);
$kasir = login_uji(1);
if (cfg()['sesi_mysql']) {
    cek((int) q('SELECT COUNT(*) FROM sesi_lotus')->fetchColumn() === 3 && !is_dir($folder),
        'Dua sesi dan pembatas login tersimpan di MySQL tanpa berkas lokal');
}
foreach (['/', '/akun','/produk','/supplier','/persediaan','/repack','/barang-rusak','/kadaluwarsa','/retur','/pengeluaran','/laporan','/arsip'] as $url) {
    $html = http($pemilik, $url);
    if (substr_count($html, 'action="/keluar"') !== 1) throw new RuntimeException("Periksa header $url");
}
foreach (['/', '/persediaan','/pengeluaran'] as $url) http($kasir, $url);
cek(str_contains(http($pemilik, '/css/web.css'), '.topbar .logout-form { margin: 0 0 0 auto;'),
    'Halaman lain tetap dapat dibuka dan CSS menempatkan tombol di sisi kanan header');
$halaman = http($pemilik, '/penjualan');
cek(!str_contains($halaman,'action="/penjualan"') && !str_contains($halaman,'keranjang') && str_contains($halaman,'Transaksi hari ini'),
    'Pemilik hanya membaca transaksi harian');
foreach (['tambah','ubah','hapus','kosongkan','bayar'] as $aksi)
    http($pemilik, '/penjualan', ['role'=>'Kasir','id_akun'=>'AKN0002','aksi'=>$aksi,'jumlah'=>1,'id_produk'=>'PRD0001'],403);
cek(!q('SELECT 1 FROM penjualan')->fetch(), 'Semua aksi langsung pemilik ditolak meskipun role dikirim klien');
$halaman = http($kasir,'/penjualan');
cek(str_contains($halaman,'Tambah ke keranjang') && !str_contains($halaman,'href="/arsip"') && !str_contains($halaman,'href="/laporan"'), 'Menu kasir sesuai peran');
http($kasir, '/arsip?bulan=2', null, 403);
http($kasir, '/laporan', null, 403);
http($kasir, '/arsip', ['role'=>'Pemilik'], 403);
cek(date_default_timezone_get()==='Asia/Jakarta', 'WIB dan pembatasan laporan serta arsip kasir');

[$batch] = buat_batch('PRD0005', 8, null);
$stok = fn() => (int) q('SELECT stok_tersedia FROM persediaan WHERE id_persediaan=?',[$batch])->fetchColumn();
$tambah = ['aksi'=>'tambah','id_produk'=>'PRD0005','jumlah'=>2];
http($kasir, '/penjualan', $tambah, 302);
$keranjang = http($kasir, '/penjualan');
cek(str_contains($keranjang,'Selesaikan pembayaran') && preg_match('/name="token_bayar" value="([^"]+)"/',$keranjang,$m), 'Keranjang dan formulir pembayaran kasir');
$bayar = ['aksi'=>'bayar','token_bayar'=>$m[1],'nominal_bayar'=>30000,'metode_bayar'=>'Tunai','id_akun'=>'AKN0001','harga_jual'=>1];
http($kasir, '/penjualan', ['nominal_bayar'=>5]+$bayar, 302);
cek($stok()===8 && !q('SELECT 1 FROM penjualan')->fetch(), 'Pembayaran kurang tidak mengurangi stok');
$lokasi = http($kasir, '/penjualan', $bayar, 302);
$nota = http($kasir, $lokasi);
cek($lokasi==='/struk?no=TRX-0001' && $stok()===6 && str_contains($nota,'Natalia'), 'Kasir dari sesi menghasilkan satu nota');
http($kasir, '/penjualan', $bayar, 302);
http($kasir, '/penjualan', $tambah, 302);
http($kasir, '/penjualan');
http($kasir, '/penjualan', $bayar, 302);
cek($stok()===6 && q('SELECT COUNT(*) FROM penjualan')->fetchColumn()==1 && q('SELECT COUNT(*) FROM detail_penjualan')->fetchColumn()==1,
    'Pengiriman ulang dan token keranjang lama tidak menggandakan transaksi');
produk_ubah('PRD0005',['harga_jual'=>20000]);
$detail = http($pemilik,$lokasi);
foreach (['Sprinkle Rainbow × 2','Rp 13.500','Rp 27.000','Rp 30.000','Rp 3.000','Natalia'] as $teks)
    if (!str_contains($detail,$teks)) throw new RuntimeException("Rincian hilang: $teks");
cek(!str_contains($detail,'Transaksi baru') && substr_count($detail,'Rp 27.000')===2, 'Detail pemilik memakai harga, subtotal, total dan pembayaran asli');

$hari = hari_ini();
$kemarin = date('Y-m-d', strtotime('-1 day'));
$besok = date('Y-m-d', strtotime('+1 day'));
$contoh = ['AWAL'=>"$hari 00:00:00",'AKHIR'=>"$hari 23:59:59",'BESOK'=>"$besok 00:00:00",
    'FEB'=>'2004-02-29 23:59:59','MAR'=>'2004-03-01 00:00:00','BEDA'=>'2005-02-01 00:00:00'];
for ($i=1; $i<=51; $i++) $contoh['LAMA'.$i] = '2001-01-01 12:00:00';
foreach ($contoh as $no=>$waktu)
    q("INSERT INTO penjualan VALUES (?, 'AKN0002', ?, ?, 100, 100, 0, 'Tunai')", [$no,$no,$waktu]);
$harian = http($pemilik, '/penjualan?dari=2001-01-01');
cek(substr_count($harian,'class="nomor-nota" href="/struk?no=')===3 && str_contains($harian,'00:00:00 WIB') && str_contains($harian,'23:59:59 WIB')
    && str_contains($harian,'TRX-0001') && str_contains($harian,'Nama kasir') && str_contains($harian,'Natalia'), 'Hanya penjualan hari ini dari 00.00 sampai sebelum 00.00 berikutnya');
cek(str_contains(http($kasir,'/penjualan'),'TRX-0001'), 'Daftar hari ini juga untuk kasir');
$arsip = http($pemilik, '/arsip');
cek(substr_count($arsip,'Lihat Detail')===count($contoh)+1 && str_contains($arsip, 'TRX-0001'), 'Nota langsung masuk arsip, termasuk riwayat lebih dari 50');
foreach (['bulan=02'=>2,'tahun=2004'=>2,'bulan=2&tahun=2004'=>1,
    'dari=2004-02-29&sampai=2004-02-29'=>1, 'sampai=2004-03-01'=>53,
    'cari=RX-00'=>1,'cari=TRX&bulan=2&tahun=2004'=>0,'bulan=13'=>0,'dari=2005-01-01&sampai=2004-01-01'=>0] as $filter=>$jumlah) {
    cek(substr_count(http($pemilik, '/arsip?'.$filter),'Lihat Detail')===$jumlah, "Filter $filter");
}
q('UPDATE penjualan SET tanggal_transaksi=? WHERE nomor_struk=?',["$kemarin 23:59:59",'TRX-0001']);
cek(!str_contains(http($pemilik,'/penjualan'),'TRX-0001') && !str_contains(http($kasir,'/penjualan'),'TRX-0001')
    && str_contains(http($pemilik,'/arsip?cari=TRX-0001'),'TRX-0001') && str_contains(http($pemilik,$lokasi.'&asal=arsip'),'Rp 27.000'),
    'Pergantian hari menghapus nota dari tampilan harian, arsip dan rincian tetap tersedia');
http($kasir, $lokasi.'&asal=arsip', null, 404);
http($kasir, '/struk?no=BESOK', null, 404);
cek(str_contains(http($pemilik,'/laporan'),'Arsip Penjualan'), 'Akses nota lama dibatasi dan laporan pemilik terhubung ke arsip');
q("UPDATE akun_pengguna SET role='Pemilik' WHERE id_akun='AKN0002'");
http($kasir, '/penjualan', $tambah, 403);
cek(!str_contains(http($kasir, '/penjualan'),'Tambah ke keranjang')
    && str_contains(http($pemilik, '/arsip?cari=TRX-0001'), 'TRX-0001'), 'Perubahan role langsung berlaku dan arsip tetap utuh');
q("UPDATE akun_pengguna SET role='Kasir' WHERE id_akun='AKN0002'");
periksa_logout($kasir);
periksa_logout($pemilik);
