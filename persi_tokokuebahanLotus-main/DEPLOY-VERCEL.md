# Deploy Lotus ke Vercel dengan MySQL

Gunakan folder aplikasi yang berisi `package.json`, `php`, dan `frontend`. Pada [repo GitHub](https://github.com/gerz03/Persi_Toko_lotus), lokasinya ada di `persi_tokokuebahanLotus-main`. Jika memakai Git, Vercel juga bisa membangun dari root repo melalui Dockerfile di sana.

## Kenapa deploy sebelumnya bisa gagal

- `npm start` menjalankan PHP lokal dan menginisialisasi database. Proyek semula belum memiliki konfigurasi untuk menjalankan PHP di Vercel.
- Koneksi awal mengarah ke MySQL di komputer sendiri. Alamat `127.0.0.1` dari Vercel mengarah ke container aplikasi.
- Berkas sesi sementara tidak dibagikan antar-instance. Login dan keranjang bisa hilang ketika server berganti.
- Ada salinan lama berbasis Node.js di subfolder. Salinan tersebut tidak digunakan untuk deployment PHP.

Log deploy lama tidak tersedia di proyek baru ini. Daftar di atas berasal dari pemeriksaan kode.

## 1. Siapkan MySQL online

Gunakan database kosong khusus Lotus di layanan MySQL yang menyediakan koneksi TCP dengan TLS, InnoDB, transaksi, foreign key, dan fungsi `GET_LOCK` serta `RELEASE_LOCK`. Pastikan penyedia menerima koneksi dari komputer saat inisialisasi dan dari Vercel saat aplikasi berjalan. Gunakan hostname publik dari penyedia. Jangan membuka port MySQL XAMPP ke internet.

Jika ingin memakai data lama, buat cadangan terlebih dahulu. Pulihkan salinan database ke layanan MySQL, lalu jalankan inisialisasi pada salinan itu. Inisialisasi dapat mengubah skema lama. Data lokal tidak ikut dipindahkan lewat deploy.

## Mengelola database dengan phpMyAdmin

Di XAMPP, buka [phpMyAdmin lokal](http://localhost/phpmyadmin/) dan pilih `toko_lotus`. Jika ada 14 tabel termasuk `sesi_lotus`, tidak perlu mengimpor ulang. Untuk pemakaian lokal, jalankan `npm.cmd start` dari folder aplikasi. Data lokal dan online tersimpan terpisah.

Untuk MySQL online, buka phpMyAdmin milik penyedia hosting atau pilih server online yang sudah dikonfigurasi di phpMyAdmin. Di Vercel, isi `DB_HOST` dengan hostname server MySQL yang diberikan penyedia. Alamat halaman phpMyAdmin dipakai melalui browser saja.

Jika XAMPP sudah memiliki pilihan **Lotus Online**, buka [login server kedua](http://localhost/phpmyadmin/index.php?route=/&server=2). Gunakan `DB_USER` dan `DB_PASSWORD` dari `.env.mysql` privat. Untuk masuk ke aplikasi Lotus gunakan akun Pemilik atau Kasir. Gunakan koneksi TLS terverifikasi dan autentikasi cookie untuk server online. Jangan unggah file konfigurasi XAMPP atau tautan klaim database ke GitHub.

Untuk database kosong, langkah 2 di bawah membuat semua tabel dan akun. Jika ingin membuat tabel lewat menu **Import** di phpMyAdmin, pilih database kosong lalu impor file di folder `database` secara berurutan.

1. `akun_pengguna.sql`
2. `supplier.sql`
3. `produk.sql`
4. `operasional.sql`
5. `sesi.sql`

Setelah impor, jalankan langkah 2 untuk membuat akun dengan sandi yang di-hash oleh aplikasi. Hindari memasukkan sandi mentah ke tabel akun. Lewati `data_awal.sql` jika tidak ingin produk contoh. Untuk memindahkan data lama, ekspor dan cadangkan dulu, abaikan isi tabel sesi, lalu gunakan salinan database terpisah untuk pengujian.

## 2. Buat tabel dan akun

Gunakan PowerShell di folder aplikasi dengan Node.js 22 atau 24, npm dan PHP 8.1+ dengan `pdo_mysql` serta `mbstring`.

```powershell
if (!(Test-Path .env.mysql)) { Copy-Item .env.example .env.mysql }
notepad .env.mysql
```

Isi nilai berikut di `.env.mysql`. Pakai tanda petik untuk sandi yang memuat spasi atau tanda pagar.

| Variabel | Isi | Diperlukan di Vercel |
|---|---|---|
| `DB_HOST` | Hostname MySQL tanpa protokol dan port | Ya |
| `DB_PORT` | Port penyedia, biasanya 3306 | Ya |
| `DB_NAME` | Nama database yang sudah dibuat penyedia | Ya |
| `DB_USER` | Nama pengguna MySQL | Ya |
| `DB_PASSWORD` | Sandi pengguna MySQL | Ya |
| `DB_SSL_CA` | Isi sertifikat CA dalam format PEM jika penyedia memberi CA khusus | Jika diperlukan |
| `LOTUS_PASS_PEMILIK` | Sandi awal untuk `fheysia` | Hanya lokal |
| `LOTUS_PASS_KASIR` | Sandi awal untuk `natalia` | Hanya lokal |

Untuk CA khusus, tempel teks lengkap dari `-----BEGIN CERTIFICATE-----` hingga `-----END CERTIFICATE-----` di antara tanda petik ganda, termasuk baris baru. Jangan gunakan lokasi berkas Windows di Vercel. Jika memakai CA publik, biarkan kosong agar aplikasi menggunakan CA sistem.

Gunakan dua sandi akun yang berbeda, masing-masing 12–200 karakter. Simpan di pengelola sandi. Hindari membagikan `.env.mysql`, `.env.local`, dan direktori `.vercel`.

Setelah berkas disimpan, jalankan perintah berikut sekali untuk menyiapkan database.

```powershell
npm.cmd run db:cloud
npm.cmd run db:check
```

Untuk database yang sudah diinisialisasi, cukup jalankan `npm.cmd run db:check`. Perintah ini memeriksa TLS, 14 tabel InnoDB, fungsi kunci sesi, serta akun Pemilik dan Kasir tanpa mengubah data.

Akun MySQL untuk inisialisasi perlu izin membuat dan memperbarui tabel dalam database tujuan. Skrip membuat 13 tabel bisnis dan tabel tambahan `sesi_lotus`. Jika tabel akun kosong, kedua akun dibuat. Produk contoh tidak dimasukkan. Menjalankan ulang skrip tidak mengganti sandi akun yang sudah ada. Jika memakai data lama, ganti sandi bawaan sebelum dipakai online. Login cloud menolak sandi `12345`.

## 3. Isi variabel Vercel

Buka [Environment Variables proyek Lotus](https://vercel.com/gerz03s-projects/lotus-operasional-toko/settings/environment-variables). Pilih **Production** dan isi variabel `DB_*` dari tabel di atas jika belum tersedia, tanpa tanda petik pembungkus. Untuk aplikasi, gunakan pengguna MySQL dengan izin baca dan tulis yang dibatasi ke database Lotus. Dua sandi awal akun tidak perlu diunggah. File `.env.mysql` dipakai untuk inisialisasi dan pemeriksaan lokal.

Biarkan **Framework Preset** pada **Container** dan **Root Directory** pada folder utama (`.`). Kosongkan Build Command, Install Command, dan Output Directory. Vercel membangun `Dockerfile` dengan PHP 8.4 dan FrankenPHP. Caddy hanya menyajikan `frontend`. Berkas PHP internal dan skrip SQL berada di luar direktori publik. Lihat [panduan PHP Vercel](https://vercel.com/kb/guide/deploy-php-on-vercel-with-docker) dan [runtime Container](https://vercel.com/docs/functions/runtimes/container).

## 4. Terbitkan saat siap

Deploy otomatis untuk branch `main` dinonaktifkan di kedua `vercel.json`. Untuk mengaktifkannya nanti, hubungkan repo ke proyek yang benar dan hapus pengaturan `git.deploymentEnabled.main` dari kedua file. Deploy manual melalui CLI tetap tersedia.

**Langkah ini akan membuat situs publik.** CLI mewajibkan deployment pertama proyek ini ke Production. Jalankan hanya setelah database siap dan kamu ingin memublikasikannya.

```powershell
vercel.cmd deploy --prod
```

Gunakan URL yang dicetak CLI. Periksa bahwa `/` menuju `/login`, CSS termuat, kedua akun dapat masuk, dan tombol keluar menutup sesi. Setelah deployment pertama, gunakan `vercel.cmd deploy --environment preview` untuk menguji perubahan dengan database Preview terpisah. Setelah mengganti variabel Vercel, deploy ulang agar nilai baru dipakai.

## Jika muncul kendala

| Gejala | Pemeriksaan |
|---|---|
| Windows menampilkan `EPERM ... symlink` saat `vercel build` | CLI lokal gagal membuat tautan di cache. Build container lokal juga memerlukan Docker. Perintah deploy biasa menggunakan build di Vercel dan tidak memerlukan `--prebuilt`. |
| `503` saat masuk | Periksa pengaturan Production, izin jaringan, TLS, dan hasil `npm.cmd run db:cloud`. Periksa Runtime Logs pada dashboard Vercel. |
| `Access denied` atau `Unknown database` | Cocokkan pengguna, sandi, izin, dan nama database dengan panel penyedia. |
| Verifikasi sertifikat gagal | Gunakan hostname yang sesuai sertifikat dan CA resmi dari penyedia. |
| Login berhasil lalu keluar sendiri | Periksa tabel `sesi_lotus`, dukungan kunci MySQL, dan akses HTTPS. |
| Halaman 404 atau 502 | Cek preset Container, folder utama, log build, dan log startup FrankenPHP. Port bawaan 80 diatur oleh Dockerfile dan Caddyfile. |
