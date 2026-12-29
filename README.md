# Lotus — Operasional Toko

Kode PHP dan MySQL ada di [folder aplikasi](persi_tokokuebahanLotus-main/). Buka [panduan Vercel, MySQL, dan phpMyAdmin](persi_tokokuebahanLotus-main/DEPLOY-VERCEL.md) untuk menyiapkan database, akun, dan variabel lingkungan.

Untuk menjalankan aplikasi di XAMPP, aktifkan MySQL lalu jalankan perintah berikut dari root repo.

```powershell
cd persi_tokokuebahanLotus-main
npm.cmd start
```

Buka [aplikasi lokal](http://localhost:3000). Untuk Vercel, pilih preset Container. Dockerfile di root repo dan di folder aplikasi sama-sama memakai FrankenPHP. Inisialisasi MySQL dilakukan terpisah sebelum deploy.

## Hak akses

| Proses | Kasir | Pemilik Toko |
|---|---|---|
| 1.1 Login, 3.1 lihat penjualan dan nota hari ini, 3.2 cek persediaan, 3.7 ajukan pengeluaran | ya | ya |
| 3.1 Keranjang, pembayaran, penerbitan nota | ya | tidak |
| Arsip Penjualan, filter riwayat dan detail nota hari sebelumnya | tidak | ya |
| 1.2 Akun, 2.1 Produk, 2.2 Supplier, restok, 3.3 Repack, 3.4 Barang rusak, 3.5 Kadaluwarsa, 3.6 Retur, keputusan pengeluaran, 4.1 Laporan | tidak | ya |

Daftar **Transaksi Penjualan** menampilkan transaksi akun kasir sejak pukul 00.00 WIB sampai sebelum 00.00 WIB hari berikutnya. Tampilan pemilik dimuat ulang setiap 30 detik. **Arsip Penjualan** memakai tabel penjualan yang sama, termasuk riwayat sebelum perubahan hak akses. Filter bulan, tahun, rentang tanggal dan sebagian nomor nota bisa digabungkan. Kedua tanggal batas termasuk dalam hasil.

Tombol **Keluar** di kanan atas menutup sesi dan mengarahkan pengguna ke halaman login. Jalankan `php tests/penjualan.php` dengan ekstensi PHP cURL untuk menguji akses dan alur penjualan. Skrip memakai server PHP lokal, sesi sementara dan database uji acak yang dihapus setelah pengujian.

## Data (MySQL, sesuai ERD)

13 entitas ERD: `akun_pengguna`, `produk`, `supplier`, `persediaan`, `restok`, `detail_restok`, `repack`, `penjualan`, `detail_penjualan`, `retur`, `barang_rusak`, `barang_kadaluwarsa`, `pengeluaran_operasional`.

Semua ID berupa teks berformat kode (`varchar(20)`; akun `varchar(12)`): `AKN0001`, `PRD0001`, `SUP0001`, `PSD0001` (persediaan per batch), `RST0001`, `DRS0001`, `PNJ0001`, `DPJ0001`, `RPK0001`, `RSK0001`, `KDL0001`, `RTR0001`, `PGL0001`.

Alur singkat penjualan: kasir memasukkan keranjang, server memeriksa stok per batch (batch yang paling cepat kadaluwarsa dijual lebih dulu, batch `DalamRetur` atau yang sudah mencapai H-3 bulan diblokir), mencatat `penjualan` dan `detail_penjualan`, lalu mengurangi `persediaan`.

Pengambilan stok yang melibatkan beberapa tabel dilakukan dalam satu transaksi database, sehingga bila satu langkah gagal, tidak ada data yang setengah tersimpan.

## Produk, batch, dan kerugian

- Di **Data Produk**, buka **Tambah Data**, pilih supplier, lalu gunakan **+ Tambah baris** untuk mengisi beberapa produk. **Simpan semua produk** menjalankan satu transaksi. Baris gagal dapat diperbaiki tanpa mengisi ulang daftar. Kategori memuat pilihan bawaan dan kategori yang sudah tersimpan.
- Di **Persediaan & Stok**, masukkan tanggal kedaluwarsa dan batas retur/KDL Warehouse saat restok. Untuk batch lama gunakan **Atur batas**. Tanggal kosong pada batas retur berarti menunggu keputusan supplier. Batch tanpa tanggal kedaluwarsa tidak memiliki peringatan berbasis tanggal.
- Sistem memakai bulan kalender dan zona waktu Asia/Jakarta. Pada H-6 bulan produk non-retur diprioritaskan. Pada H-3 bulan penjualan dan repack dihentikan untuk kedua jenis produk. Kedaluwarsa aktual mengikuti tanggal batch.
- Stok non-retur yang diblokir langsung dihitung sebagai kerugian. Stok masih terlihat sampai pemilik memisahkannya di menu penanganan. Untuk barang retur, hubungi supplier, lalu catat hasil pengajuan. Batas terakhir berlaku sampai akhir hari. Setelah lewat, pengajuan terbuka dan sisa penanganan masuk kerugian. Stok fisik yang masih layak dijual baru masuk kerugian setelah diblokir.
- Kerugian memakai jumlah dikali harga jual. Barang rusak langsung dihitung. Pengajuan yang masih menunggu atau selesai dengan sukses tidak menambah kerugian. **Gagal retur** adalah keputusan akhir untuk jumlah tersebut. Laporan menggunakan tanggal pengakuan dan menghitung ulang saat dibuka. Laporan yang mencakup hari ini dimuat ulang setiap 30 detik, kecuali dijeda. Pemeriksaan pergantian tanggal dilakukan saat aplikasi diakses.
- Untuk pengujian jalankan `php tests/persediaan.php` pada server MySQL pengembangan. Pengujian membuat lalu menghapus satu database uji bernama acak.

## Pembaruan dari versi lama

Cadangkan database sebelum migrasi. Jalankan `php php/init.php` atau `npm start`. Untuk skema lama dengan ID teks, supplier produk mengikuti restok terakhir dan ketentuan retur disalin dari supplier tersebut. Setelah itu kolom ketentuan pada supplier dihapus. Tinjau produk yang pernah dipasok beberapa supplier. Produk tanpa riwayat restok perlu dilengkapi manual dan sementara memakai ketentuan bisa retur.

Saat `php php/init.php` dijalankan pada database lama (ID angka dan nama kolom lama), data dipindahkan otomatis ke skema ERD (akun, produk, supplier, batch, restok, penjualan, retur, dan seterusnya). Sesi login lama dihapus sehingga semua pengguna perlu login ulang. Akun lama dengan hash scrypt tetap bisa login, lalu hash-nya diganti ke bcrypt.

Berkas JSON data toko dan log audit dari versi lama sudah tidak dipakai lagi. Satu-satunya penyimpan data adalah MySQL. Sesi login memakai sesi bawaan PHP (berkas sementara di folder temp sistem, bukan di folder proyek) dan diperiksa terhadap tabel `akun_pengguna` pada setiap permintaan, sehingga akun yang dinonaktifkan atau diubah kata sandinya langsung kehilangan sesi.
