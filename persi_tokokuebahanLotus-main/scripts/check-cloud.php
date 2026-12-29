<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
putenv('LOTUS_CLOUD=1');
require dirname(__DIR__) . '/php/lib.php';

// Pemeriksaan koneksi dan skema saja. Tidak mengubah data toko.
$tls = q("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetchColumn(1);
if (!$tls) throw new RuntimeException('Koneksi MySQL tidak memakai TLS.');
echo 'MySQL ', pdo()->getAttribute(PDO::ATTR_SERVER_VERSION), " terhubung melalui TLS.\n";

$tabel = ['akun_pengguna','supplier','produk','persediaan','restok','detail_restok',
    'repack','penjualan','detail_penjualan','barang_kadaluwarsa','retur','barang_rusak',
    'pengeluaran_operasional','sesi_lotus'];
$ada = q("SELECT TABLE_NAME FROM information_schema.tables
    WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'")->fetchAll(PDO::FETCH_COLUMN);
$kurang = array_diff($tabel, $ada);
if ($kurang) throw new RuntimeException('Tabel InnoDB belum siap: ' . implode(', ', $kurang));

$kunci = 'lotus-check-' . bin2hex(random_bytes(12));
if ((int) q('SELECT GET_LOCK(?, 1)', [$kunci])->fetchColumn() !== 1 ||
    (int) q('SELECT RELEASE_LOCK(?)', [$kunci])->fetchColumn() !== 1) {
    throw new RuntimeException('Kunci sesi MySQL tidak tersedia.');
}
echo "14 tabel InnoDB dan kunci sesi siap.\n";
$peran = q("SELECT DISTINCT role FROM akun_pengguna WHERE status_aktif='Aktif'")->fetchAll(PDO::FETCH_COLUMN);
if (array_diff(['Pemilik','Kasir'], $peran)) throw new RuntimeException('Periksa akun Pemilik dan Kasir yang aktif.');
echo "Akun Pemilik dan Kasir aktif.\n";
