<?php
// php tests/persediaan.php — hanya memakai database uji acak pada server MySQL yang dikonfigurasi.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('LOTUS_DB_DSN')) exit(1);
$uji = 'lotus_uji_' . bin2hex(random_bytes(8));
putenv("DB_NAME=$uji");
$konfig = (require __DIR__ . '/../php/config.php')['db'];
$server = new PDO("mysql:host={$konfig['host']};port={$konfig['port']}", $konfig['user'], $konfig['password']);
$server->exec("CREATE DATABASE `$uji` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
register_shutdown_function(static fn() => $server->exec("DROP DATABASE `$uji`"));
require __DIR__ . '/../php/init.php';
require __DIR__ . '/../php/aksi.php';

function cek(bool $ok, string $pesan): void {
    if (!$ok) throw new RuntimeException($pesan);
    echo "OK  $pesan\n";
}
function ditolak(callable $aksi): bool {
    try { $aksi(); } catch (Tolak $e) { return true; }
    return false;
}
function rugi(): int { return laporan('2000-01-01', hari_ini())['kerugian']['total']; }

$akun = 'AKN0001';
$sup = supplier_tambah(['nama_supplier'=>'Uji','nomor_telepon'=>'123456','alamat'=>'Kota']);
$produk = ['kategori'=>'Bumbu','satuan'=>'kg','harga_jual'=>1000,'batas_stok_minimum'=>1];
$a = ['nama_produk'=>'A','ketentuan_retur'=>'NoRetur'] + $produk;
$b = ['nama_produk'=>'B','ketentuan_retur'=>'BisaRetur'] + $produk;
cek(ditolak(fn() => produk_tambah_banyak($sup, [$a,$a])) && !q("SELECT 1 FROM produk WHERE nama_produk='A'")->fetch(), 'Duplikat membatalkan seluruh penyimpanan');
cek(produk_tambah_banyak($sup, [$a,$b]) === 2, 'Satu supplier dengan dua ketentuan produk');
[$idA,$idB] = q("SELECT id_produk FROM produk WHERE id_supplier=? ORDER BY nama_produk",[$sup])->fetchAll(PDO::FETCH_COLUMN);
$hari = hari_ini();
[$h3,$h6,$jauh] = q('SELECT DATE_ADD(?, INTERVAL 3 MONTH), DATE_ADD(?, INTERVAL 6 MONTH), DATE_ADD(?, INTERVAL 1 YEAR)', [$hari,$hari,$hari])->fetch(PDO::FETCH_NUM);
$awal = rugi();
[$blok] = buat_batch($idA, 10, $h3);
[$prior] = buat_batch($idA, 4, $h6);
[$normal] = buat_batch($idA, 5, $jauh);
[$bisa] = buat_batch($idB, 8, $h3);
$stok = array_column(persediaan_cari(''), 'status_jual', 'id_persediaan');
cek($stok[$blok]==='Stop jual' && $stok[$prior]==='Prioritas' && $stok[$normal]==='Normal' && $stok[$bisa]==='Stop jual', 'Batas kalender H-6 dan H-3 per batch');
$kasir = 'AKN0002';
cek(ditolak(fn() => jual([$idA=>1], 'Tunai', '', $akun)) && stok_total($idA)===19, 'Pemilik tidak dapat menjalankan penjualan');
cek(stok_jual()[$idA]['stok']==9 && ditolak(fn() => jual([$idA=>10], 'Tunai', '', $kasir)) && stok_total($idA)===19, 'Checkout menolak stok diblokir dan rollback');
jual([$idA=>2], 'Tunai', '', $kasir);
cek(q('SELECT id_persediaan FROM detail_penjualan')->fetchColumn()===$prior, 'FEFO hanya mengambil batch layak jual');
cek(ditolak(fn()=>repack(['id_produk'=>$idA,'id_batch_induk'=>$blok,'jumlah_induk_digunakan'=>1,'jumlah_kemasan_dihasilkan'=>2],$akun)), 'Batch diblokir tidak bisa direpack');
cek(rugi()===$awal+10000, 'Hanya non-retur rugi otomatis pada H-3');
produk_ubah($idA,['harga_jual'=>1200]);
kadaluwarsa_catat(['id_batch'=>$blok,'jumlah_kadaluwarsa'=>4],$akun);
cek(rugi()===$awal+10000, 'Harga dibekukan dan penanganan parsial tidak menggandakan rugi');
barang_rusak(['id_batch'=>$blok,'jumlah_rusak'=>1,'jenis_kerusakan'=>'Sobek'],$akun);
cek(rugi()===$awal+10000, 'Memisahkan barang yang sudah rugi sebagai rusak mempertahankan nilai');
barang_rusak(['id_batch'=>$normal,'jumlah_rusak'=>2,'jenis_kerusakan'=>'Bocor'],$akun);
cek(rugi()===$awal+12400, 'Barang rusak langsung dihitung');
$retur = ['status_retur'=>'Diajukan','keterangan'=>'Uji','jumlah_retur'=>2];
cek(ditolak(fn()=>retur_catat(['id_batch'=>$blok]+$retur,$akun)), 'Non-retur ditolak oleh server');
kadaluwarsa_catat(['id_batch'=>$bisa,'jumlah_kadaluwarsa'=>5],$akun);
$idK = kadaluwarsa_daftar()[0]['id_kadaluwarsa'];
$kr = ['id_kadaluwarsa'=>$idK]+$retur;
$ditolak = retur_catat($kr,$akun);
retur_catat(['status_retur'=>'Selesai']+$kr,$akun);
cek(rugi()===$awal+12400, 'Menunggu konfirmasi dan sukses retur tidak rugi');
retur_ubah_status($ditolak,'Ditolak');
cek(rugi()===$awal+14400 && ditolak(fn()=>retur_catat($kr,$akun)), 'Retur gagal sebagian terhitung tepat sekali');
$langsung = retur_catat(['id_batch'=>$bisa]+$retur,$akun);
retur_ubah_status($langsung,'Ditolak');
cek(stok_total($idB)===1 && rugi()===$awal+16400, 'Penolakan langsung tidak mengembalikan unit ke stok');
[$lewat] = buat_batch($idB, 10, $h3, $hari);
kadaluwarsa_catat(['id_batch'=>$lewat,'jumlah_kadaluwarsa'=>6],$akun);
$idK = kadaluwarsa_daftar()[0]['id_kadaluwarsa'];
retur_catat(['id_kadaluwarsa'=>$idK]+$retur,$akun);
retur_catat(['id_batch'=>$lewat]+$retur,$akun);
cek(rugi()===$awal+16400, 'Tanggal batas masih berlaku');
ubah_batas_retur(['id_batch'=>$lewat, 'batas_retur'=>date('Y-m-d',strtotime('-1 day'))]);
cek(rugi()===$awal+26400 && rugi()===$awal+26400, 'Lewat batas mencakup sisa fisik, sisa KDL, dan dua pengajuan tanpa duplikasi');
cek(laporan('2000-01-01',date('Y-m-d',strtotime('-1 day')))['kerugian']['total']===$awal, 'Periode sebelum transaksi tetap sama');
[$tanpa] = buat_batch($idB, 3, null);
[$leap] = buat_batch($idB, 0, '2028-05-31');
$tanggal = array_column(persediaan_cari(''), null, 'id_persediaan');
cek($tanggal[$leap]['h3']==='2028-02-29' && $tanggal[$leap]['h6']==='2027-11-30', 'Akhir bulan dan tahun kabisat');
cek($tanggal[$tanpa]['status_jual']==='Normal', 'Batch tanpa tanggal tidak diberi peringatan palsu');
[$lama] = buat_batch($idB, 1, date('Y-m-d',strtotime('-1 day')));
cek(rugi()===$awal+26400, 'Kedaluwarsa tanpa tenggat menunggu konfirmasi');
kadaluwarsa_catat(['id_batch'=>$lama,'jumlah_kadaluwarsa'=>1,'gagal'=>'1'],$akun);
cek(rugi()===$awal+27400, 'Konfirmasi gagal tanpa tenggat menambah kerugian');
