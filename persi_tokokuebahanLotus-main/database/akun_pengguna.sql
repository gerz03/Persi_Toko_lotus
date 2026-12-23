CREATE TABLE akun_pengguna (
  id_akun      VARCHAR(12)  NOT NULL,
  nama_lengkap VARCHAR(100) NOT NULL,
  username     VARCHAR(50)  NOT NULL,
  password     VARCHAR(255) NOT NULL,
  role         ENUM('Pemilik', 'Kasir') NOT NULL,
  status_aktif ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  PRIMARY KEY (id_akun),
  UNIQUE KEY uq_akun_username (username)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
