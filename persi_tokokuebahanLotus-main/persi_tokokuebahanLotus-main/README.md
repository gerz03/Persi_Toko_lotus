# Lotus — Operasional Toko

```
Lotus-Project/
├── frontend/
│   ├── index.html      # struktur halaman
│   ├── css/style.css   # seluruh gaya
│   └── js/
│       ├── app.js      # logika tampilan dan proses operasional
│       └── sync.js     # mengirim perubahan data ke backend
├── backend/server.js   # server Node.js (tanpa dependensi)
└── database/           # data dan relasi berbasis file JSON
```

Jalankan: `npm start` (atau `node backend/server.js`), lalu buka http://localhost:3000

## Login

Halaman login tersedia saat aplikasi dibuka. Gunakan akun demo berikut:

| Peran | Nama pengguna | Kata sandi |
|---|---|---|
| Pemilik Toko | `owner` | `lotus123` |
| Kasir | `cashier` | `lotus123` |

---

## Penjelasan isi folder

Anggap aplikasi ini seperti toko dengan tiga bagian: **etalase** (yang dilihat pengguna), **kasir di belakang** (yang mengurus data), dan **buku catatan** (tempat semua data disimpan).

### `frontend/` — etalase (tampilan yang dilihat di browser)

| File | Fungsinya |
|---|---|
| `index.html` | Kerangka halaman: menu samping (sidebar), bilah atas (navbar), dan area isi. Isi tiap halaman diisi otomatis oleh `app.js`. |
| `css/style.css` | Semua urusan tampilan: warna, ukuran huruf, jarak, kartu, tabel, tombol. Mau mengubah penampilan? Cukup file ini. |
| `js/app.js` | "Otak" aplikasi. Menampilkan tiap halaman, menangani klik tombol, menghitung keranjang kasir, dan **mengurangi stok otomatis saat barang terjual**. |
| `js/sync.js` | "Petugas pencatat". Tiap 1 detik ia memeriksa apakah ada data yang berubah, lalu mengirimnya ke backend agar tersimpan. |

### `backend/` — kasir di belakang

| File | Fungsinya |
|---|---|
| `server.js` | Server kecil yang jalan di komputer kamu. Tugasnya ada tiga: menyajikan halaman ke browser, memberikan data terakhir saat halaman dibuka, dan menyimpan perubahan ke folder `database/`. Tidak perlu `npm install` karena tidak memakai library tambahan. |

### `database/` — buku catatan (semua data toko)

Semua data disimpan sebagai file teks biasa (`.json`) yang bisa dibuka dengan editor. Isinya:

| File | Isinya |
|---|---|
| `products.json` | Daftar produk: ID, nama, kategori, satuan, harga, stok agregat, stok minimum, dan status aktif. Tanggal kedaluwarsa disimpan per batch. |
| `stockLog.json` | Riwayat pergerakan stok dengan referensi sumber, batch, jumlah sebelum/sesudah untuk penyesuaian, alasan, waktu, dan petugas. |
| `salesLog.json` | Header transaksi dan detail produk: nomor/tanggal, kasir, jumlah, harga satuan, subtotal, metode pembayaran, nominal diterima, dan kembalian. |
| `expenses.json` | Pengajuan operasional beserta pencatat, penyetuju/pemutus, status, dan alasan penolakan. |
| `returns.json` | Pengajuan dan keputusan retur per produk/batch. Daftar kedaluwarsa dibentuk dari `batches.json`. |
| `state.json` | Penghitung penjualan dan transaksi untuk tanggal aktif, nomor transaksi/pengeluaran berikutnya, dan aktivitas terbaru. |
| `batches.json` | Stok dan tanggal kedaluwarsa per batch; `productId` menghubungkan batch ke produk. |
| `repackTransactions.json` | Catatan transaksi repack: produk/batch asal, jumlah pemakaian, produk/batch hasil, jumlah hasil, dan petugas. |
| `users.json` | Pengguna, identitas, dan peran akun demo. |

### Relasi dan proses data

Penyimpanan proyek ini menggunakan JSON, bukan database SQL. Berkas-berkas tersebut menjadi representasi fisik yang dipakai UI:

- **PRODUK** (`products.json`): `id`, nama, kategori, satuan, harga, stok agregat, stok minimum, dan status aktif. Kondisi stok menipis dihitung terpisah dari status aktif.
- **BATCH_PRODUK** (`batches.json`): ID batch, `productId`, tanggal kedaluwarsa, dan stok. Penjualan memakai batch dengan tanggal kedaluwarsa terdekat; penyesuaian, retur, dan repack mencatat batch yang berubah.
- **PENJUALAN / DETAIL_PENJUALAN** (`salesLog.json`): transaksi lunas menyimpan tanggal, kasir, metode, nominal dibayar, kembalian, serta rincian produk, jumlah, harga satuan, dan subtotal. Struk baru ditawarkan setelah transaksi berhasil.
- **RIWAYAT_PRODUK** (`stockLog.json`): perubahan stok menyimpan referensi transaksi/sumber, petugas, batch, jumlah sebelum/sesudah (untuk penyesuaian), dan alasan.
- **TRANSAKSI_REPACK** (`repackTransactions.json`): setiap repack menyimpan dua produk, batch sumber/hasil, jumlah dipakai/dihasilkan, dan pengguna; kedua saldo batch diperbarui.
- **RETUR_PRODUK** (`returns.json`): pengajuan menyimpan batch, produk, jumlah, alasan, tanggal, pengaju, status, dan pengguna yang memproses. Pengajuan menunggu tidak mengurangi stok; stok berubah ketika disetujui.
- **PENGELUARAN_OPERASIONAL** (`expenses.json`): pencatat dan penyetuju disimpan terpisah (`createdById`, `approvedById`). Penolakan wajib memiliki alasan.

Alur UI mengikuti pemisahan proses DFD: **6.1** memilih periode, **6.2** menyusun penjualan, **6.3** menyusun retur, **6.4** menyusun pengeluaran, dan **6.5** menampilkan hasil; data sumbernya DS2, DS4, dan DS5. Pembayaran memvalidasi nominal sebelum lunas dan menyimpan detail transaksi. Proses **3.2–3.4** mencatat penyesuaian sebelum/sesudah, memperbarui stok, dan menyimpan riwayat; repack juga menyimpan dua sisi stok dalam transaksi khusus. Proses **4.1** menampilkan batch kedaluwarsa, terpisah dari pengajuan retur **4.2**. Persetujuan pengeluaran menyimpan identitas pemutus dan alasan penolakan. Dokumen gambar ERD/DFD tidak tersedia di repositori ini, sehingga relasi dan alur runtime dijelaskan di sini.

> **Jangan hapus atau ubah manual file di `database/` saat server sedang berjalan**, karena server menimpa file-file ini setiap ada perubahan dari aplikasi. Kalau perlu mengubahnya, matikan server dulu.

### Alur singkat: apa yang terjadi saat barang terjual?

1. Kasir memilih produk, lalu menekan **Lanjut ke Pembayaran** dan menyelesaikan pembayaran.
2. `app.js` langsung **mengurangi stok** produk tersebut dan menambah catatan di riwayat stok.
3. Tampilan Pemilik Toko ikut berubah: kalau stok menyentuh batas minimum, produk muncul sebagai **Stok menipis** (atau **Habis** jika 0) di dashboard, Data Produk, dan angka merah di menu Persediaan & Stok.
4. Sekitar 1 detik kemudian `sync.js` mengirim perubahan ke `server.js`, dan `server.js` menuliskannya ke file di `database/`. Saat halaman dibuka lagi, data terakhir tetap ada.

### Cara menjalankan

```
npm start
```

Lalu buka http://localhost:3000. Untuk berpindah antara tampilan **Pemilik Toko** dan **Kasir**, gunakan pilihan "Mode tampilan" di bagian atas halaman.
