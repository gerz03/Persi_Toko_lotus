CREATE TABLE sesi_lotus (
  kunci CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  data MEDIUMBLOB NOT NULL,
  berakhir BIGINT NOT NULL,
  PRIMARY KEY (kunci),
  INDEX idx_sesi_berakhir (berakhir)
) ENGINE = InnoDB;
