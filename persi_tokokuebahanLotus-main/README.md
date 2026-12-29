# Lotus — Operasional Toko

Aplikasi operasional Toko Bahan Kue Lotus (Palembang). Sesuai DFD fisik dan ERD, seluruh aplikasi berjalan dengan **HTML/PHP** dan data disimpan di **MySQL**. Tidak ada Node.js, tidak ada JavaScript, dan tidak ada berkas JSON sebagai penyimpan data: formulir HTML dikirim ke PHP, PHP membaca/menulis MySQL, lalu hasilnya ditampilkan sebagai halaman HTML.

```
Lotus-Project/
├── frontend/css/            # style.css (gaya dasar), ui.css (tampilan, ikon), web.css (tambahan halaman)
├── php/                     # HTML/PHP: setiap halaman dibuat di server, tanpa JavaScript
│   ├── router.php           # pintu masuk: memilih halaman, memeriksa login dan hak akses
│   ├── halaman.php          # halaman HTML tiap sub proses (1.1 Login, 1.2 Akun, 2.1 Produk, 2.2 Supplier, 3.1-3.7 Operasional, 4.1 Laporan)
│   ├── aksi.php             # proses bisnis dan query MySQL tiap sub proses
│   ├── batch.php            # batas penjualan, tenggat retur, dan rincian kerugian
│   ├── web.php              # tampilan bersama: tata letak, tabel, formulir, pesan, token CSRF
│   ├── lib.php              # koneksi MySQL (PDO), pembuatan ID, sesi login, pembatas login
│   ├── init.php             # membuat basis data dan tabel, memindahkan data lama, akun awal, produk contoh
│   ├── setel_akun.php       # (opsional) menyetel akun awal pada database yang sudah berisi: npm run akun
│   ├── scrypt.php           # memeriksa kata sandi lama (scrypt) dari versi sebelumnya
│   └── config.php           # pengaturan (koneksi MySQL, akun awal)
└── database/                # skrip SQL (sesuai ERD)
    ├── akun_pengguna.sql    # DS 1
    ├── produk.sql           # DS 2
    ├── supplier.sql         # DS 3
    ├── operasional.sql      # persediaan (DS 4), restok, detail_restok, repack, penjualan, detail_penjualan (DS 5), retur (DS 6), barang_rusak (DS 7), pengeluaran_operasional (DS 8), barang_kadaluwarsa (DS 9)
    └── data_awal.sql        # produk contoh untuk instalasi baru
```

## Deploy ke Vercel

Ikuti [panduan Vercel dan MySQL](DEPLOY-VERCEL.md). Proyek menggunakan Container dengan FrankenPHP. Untuk instalasi online baru, jalankan `npm run db:cloud` setelah mengisi `.env.mysql`. Sesi dan pembatas login disimpan di tabel tambahan `sesi_lotus`. Akun contoh bersandi bawaan hanya untuk pengembangan lokal.

## Cara menjalankan secara lokal

1. Pasang **PHP 8.1+ (CLI)** dengan ekstensi `pdo_mysql` dan `mbstring`, dan **MySQL** (mis. XAMPP atau MySQL Installer). Pastikan perintah `php` dapat dipanggil dari terminal dan MySQL berjalan.
2. Dari folder proyek (bukan dari folder `frontend`), jalankan `npm start` (atau `npm run dev`). Perintah ini menjalankan `php php/init.php` (membuat tabel dan akun awal) lalu `php -S localhost:3000`.
   Tanpa npm: `php php/init.php` lalu `php -S localhost:3000 -t frontend php/router.php`.
3. Buka http://localhost:3000

Pengaturan lewat variabel lingkungan: `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD`, `DB_NAME` (bawaan: `127.0.0.1`, `3306`, `root`, kosong, `toko_lotus`).

## Akun awal

Dibuat otomatis bila tabel akun masih kosong: `fheysia` (Pemilik Toko) dan `natalia` (Kasir), kata sandi awal `12345`. **Ganti segera** lewat menu Kelola Akun. Kata sandi awal dapat diatur dengan `LOTUS_PASS_PEMILIK` dan `LOTUS_PASS_KASIR` sebelum menjalankan `init.php`. Untuk database yang sudah berisi: `npm run akun`.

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
