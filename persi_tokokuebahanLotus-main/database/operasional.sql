CREATE TABLE persediaan (
  id_persediaan       VARCHAR(20) NOT NULL,
  id_produk           VARCHAR(20) NOT NULL,
  nomor_batch         VARCHAR(20) NOT NULL,
  tanggal_kadaluwarsa DATE        NULL,
  tanggal_masuk       DATE        NULL,
  batas_retur         DATE        NULL,
  tanggal_rugi        DATE        NULL,
  harga_rugi          INT         NULL,
  stok_tersedia       INT         NOT NULL DEFAULT 0,
  status_retur        ENUM('Normal', 'DalamRetur') NOT NULL DEFAULT 'Normal',
  PRIMARY KEY (id_persediaan),
  UNIQUE KEY uq_persediaan_batch (id_produk, nomor_batch),
  CONSTRAINT ck_persediaan_stok CHECK (stok_tersedia >= 0),
  CONSTRAINT fk_persediaan_id_produk FOREIGN KEY (id_produk) REFERENCES produk (id_produk)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE restok (
  id_restok       VARCHAR(20) NOT NULL,
  id_supplier     VARCHAR(20) NOT NULL,
  id_akun         VARCHAR(20) NOT NULL,
  nomor_nota      VARCHAR(25) NOT NULL,
  tanggal_restok DATETIME    NOT NULL,
  total_biaya     INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (id_restok),
  CONSTRAINT ck_restok_total CHECK (total_biaya >= 0),
  CONSTRAINT fk_restok_id_supplier FOREIGN KEY (id_supplier) REFERENCES supplier (id_supplier),
  CONSTRAINT fk_restok_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE detail_restok (
  id_detail_restok    VARCHAR(20) NOT NULL,
  id_restok           VARCHAR(20) NOT NULL,
  id_produk           VARCHAR(20) NOT NULL,
  nomor_batch         VARCHAR(20) NOT NULL,
  tanggal_kadaluwarsa DATETIME    NULL,
  jumlah_masuk        INT         NOT NULL,
  harga_beli          INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (id_detail_restok),
  CONSTRAINT ck_detail_restok_jumlah CHECK (jumlah_masuk > 0 AND harga_beli >= 0),
  CONSTRAINT fk_detail_restok_id_restok FOREIGN KEY (id_restok) REFERENCES restok (id_restok),
  CONSTRAINT fk_detail_restok_id_produk FOREIGN KEY (id_produk) REFERENCES produk (id_produk)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE repack (
  id_repack            VARCHAR(20)  NOT NULL,
  id_akun              VARCHAR(20)  NOT NULL,
  id_persediaan_asal   VARCHAR(20)  NOT NULL,
  id_persediaan_hasil  VARCHAR(20)  NOT NULL,
  tanggal_repack       DATE         NOT NULL,
  jumlah_asal          INT          NOT NULL,
  jumlah_hasil         INT          NOT NULL,
  keterangan           VARCHAR(255) NULL,
  PRIMARY KEY (id_repack),
  CONSTRAINT ck_repack_jumlah CHECK (jumlah_asal > 0 AND jumlah_hasil > 0),
  CONSTRAINT fk_repack_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun),
  CONSTRAINT fk_repack_id_persediaan_asal FOREIGN KEY (id_persediaan_asal) REFERENCES persediaan (id_persediaan),
  CONSTRAINT fk_repack_id_persediaan_hasil FOREIGN KEY (id_persediaan_hasil) REFERENCES persediaan (id_persediaan)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE penjualan (
  id_penjualan      VARCHAR(20) NOT NULL,
  id_akun           VARCHAR(20) NOT NULL,
  nomor_struk       VARCHAR(20) NOT NULL,
  tanggal_transaksi DATETIME    NOT NULL,
  total_harga       INT         NOT NULL,
  nominal_bayar     INT         NOT NULL,
  kembalian         INT         NOT NULL,
  metode_bayar      ENUM('Tunai', 'QRIS', 'TransferBank') NOT NULL,
  PRIMARY KEY (id_penjualan),
  UNIQUE KEY uq_penjualan_nomor (nomor_struk),
  CONSTRAINT ck_penjualan_total CHECK (total_harga >= 0 AND nominal_bayar >= 0 AND kembalian >= 0),
  CONSTRAINT fk_penjualan_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE detail_penjualan (
  id_detail_penjualan VARCHAR(20) NOT NULL,
  id_penjualan        VARCHAR(20) NOT NULL,
  id_persediaan       VARCHAR(20) NOT NULL,
  jumlah              INT         NOT NULL,
  harga_satuan        INT         NOT NULL,
  subtotal            INT         NOT NULL,
  diskon              INT         NOT NULL DEFAULT 0,
  PRIMARY KEY (id_detail_penjualan),
  CONSTRAINT ck_detail_penjualan_jumlah CHECK (jumlah > 0 AND diskon >= 0 AND subtotal >= 0),
  CONSTRAINT fk_detail_penjualan_id_penjualan FOREIGN KEY (id_penjualan) REFERENCES penjualan (id_penjualan),
  CONSTRAINT fk_detail_penjualan_id_persediaan FOREIGN KEY (id_persediaan) REFERENCES persediaan (id_persediaan)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE barang_kadaluwarsa (
  id_kadaluwarsa     VARCHAR(20)  NOT NULL,
  id_akun            VARCHAR(20)  NOT NULL,
  id_persediaan      VARCHAR(20)  NOT NULL,
  tanggal_catat      DATETIME     NOT NULL,
  jumlah_kadaluwarsa INT          NOT NULL,
  jenis_penanganan   ENUM('BisaRetur', 'NoRetur') NOT NULL,
  status_penanganan  ENUM('MenungguRetur', 'DalamRetur', 'SelesaiRetur', 'Dihapuskan') NOT NULL,
  harga_satuan       INT          NOT NULL,
  tanggal_rugi       DATE         NULL,
  nilai_kerugian     BIGINT       NOT NULL,
  keterangan         VARCHAR(255) NULL,
  PRIMARY KEY (id_kadaluwarsa),
  CONSTRAINT ck_kadaluwarsa_jumlah CHECK (jumlah_kadaluwarsa > 0 AND nilai_kerugian >= 0),
  CONSTRAINT fk_barang_kadaluwarsa_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun),
  CONSTRAINT fk_barang_kadaluwarsa_id_persediaan FOREIGN KEY (id_persediaan) REFERENCES persediaan (id_persediaan)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE retur (
  id_retur       VARCHAR(20)  NOT NULL,
  id_persediaan  VARCHAR(20)  NOT NULL,
  id_supplier    VARCHAR(20)  NULL,
  id_akun        VARCHAR(20)  NULL,
  id_kadaluwarsa VARCHAR(20)  NULL,
  tanggal_catat  DATE         NOT NULL,
  tanggal_retur  DATE         NULL,
  tanggal_gagal  DATE         NULL,
  nilai_kerugian BIGINT       NOT NULL DEFAULT 0,
  jumlah_retur   INT          NOT NULL,
  status_retur   ENUM('Diajukan', 'ProsesRetur', 'Selesai', 'Ditolak') NOT NULL,
  keterangan     VARCHAR(255) NULL,
  PRIMARY KEY (id_retur),
  CONSTRAINT ck_retur_jumlah CHECK (jumlah_retur > 0),
  CONSTRAINT fk_retur_id_persediaan FOREIGN KEY (id_persediaan) REFERENCES persediaan (id_persediaan),
  CONSTRAINT fk_retur_id_supplier FOREIGN KEY (id_supplier) REFERENCES supplier (id_supplier),
  CONSTRAINT fk_retur_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun),
  CONSTRAINT fk_retur_id_kadaluwarsa FOREIGN KEY (id_kadaluwarsa) REFERENCES barang_kadaluwarsa (id_kadaluwarsa)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE barang_rusak (
  id_barang_rusak   VARCHAR(20)  NOT NULL,
  id_persediaan     VARCHAR(20)  NOT NULL,
  id_akun           VARCHAR(20)  NOT NULL,
  tanggal_rusak     DATETIME     NOT NULL,
  tanggal_rugi      DATE         NULL,
  jumlah_rusak      INT          NOT NULL,
  alasan_kerusakan  VARCHAR(50)  NOT NULL,
  keterangan        VARCHAR(255) NULL,
  nilai_kerugian    BIGINT       NOT NULL,
  PRIMARY KEY (id_barang_rusak),
  CONSTRAINT ck_barang_rusak_jumlah CHECK (jumlah_rusak > 0 AND nilai_kerugian >= 0),
  CONSTRAINT fk_barang_rusak_id_persediaan FOREIGN KEY (id_persediaan) REFERENCES persediaan (id_persediaan),
  CONSTRAINT fk_barang_rusak_id_akun FOREIGN KEY (id_akun) REFERENCES akun_pengguna (id_akun)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE pengeluaran_operasional (
  id_pengeluaran     VARCHAR(20)  NOT NULL,
  id_pengaju         VARCHAR(20)  NOT NULL,
  id_penyetuju       VARCHAR(20)  NULL,
  tanggal_pengajuan  DATETIME     NOT NULL,
  keperluan          VARCHAR(150) NOT NULL,
  nominal            INT          NOT NULL,
  bukti_pengeluaran  BLOB         NULL,
  status_persetujuan ENUM('Menunggu', 'Disetujui', 'Ditolak') NOT NULL DEFAULT 'Menunggu',
  tanggal_keputusan  DATETIME     NULL,
  catatan_pemilik    VARCHAR(150) NULL,
  PRIMARY KEY (id_pengeluaran),
  CONSTRAINT ck_pengeluaran_nominal CHECK (nominal > 0),
  CONSTRAINT fk_pengeluaran_operasional_id_pengaju FOREIGN KEY (id_pengaju) REFERENCES akun_pengguna (id_akun),
  CONSTRAINT fk_pengeluaran_operasional_id_penyetuju FOREIGN KEY (id_penyetuju) REFERENCES akun_pengguna (id_akun)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
