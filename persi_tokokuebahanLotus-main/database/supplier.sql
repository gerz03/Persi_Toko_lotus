CREATE TABLE supplier (
  id_supplier     VARCHAR(20)  NOT NULL,
  nama_supplier   VARCHAR(100) NOT NULL,
  no_telepon      VARCHAR(20)  NOT NULL,
  alamat          TEXT         NOT NULL,
  PRIMARY KEY (id_supplier),
  UNIQUE KEY uq_supplier_nama (nama_supplier)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
