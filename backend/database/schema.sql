-- ============================================================
--  Bank Sampah Kelurahan Binong - Skema MySQL / MariaDB
--  Sesuai ERD 6 tabel (bank_sampah_unit, users, kategori_sampah,
--  transaksi_setor, detail_setor, transaksi_tarik)
--
--  Cara pakai (XAMPP): buka phpMyAdmin -> tab Import -> pilih file ini.
--  File ini akan MEMBUAT ULANG database `bank_sampah` dari nol
--  (data lama hilang), jadi jangan di-import ke database yang sudah
--  berisi data asli.
-- ============================================================

DROP DATABASE IF EXISTS bank_sampah;
CREATE DATABASE bank_sampah CHARACTER SET utf8mb4;
USE bank_sampah;

SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- 1. bank_sampah_unit : Bank Utama (kelurahan) + unit tiap RW
-- ------------------------------------------------------------
CREATE TABLE bank_sampah_unit (
  id_unit      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama_unit    VARCHAR(100) NOT NULL,
  tipe_unit    ENUM('utama','unit_rw') NOT NULL,
  rw           VARCHAR(10)  NULL,
  nama_ketua   VARCHAR(100) NOT NULL,
  status_aktif TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_unit)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 2. users : admin utama, pengurus BSU, dan warga (nasabah)
--    login = no_hp + pin_hash, saldo terbaru ada di saldo_aktif
-- ------------------------------------------------------------
CREATE TABLE users (
  id_user      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_unit      INT UNSIGNED NOT NULL,
  nama_lengkap VARCHAR(100) NOT NULL,
  no_hp        VARCHAR(15)  NOT NULL,
  pin_hash     VARCHAR(255) NOT NULL,
  role         ENUM('utama','bsu','warga') NOT NULL,
  rt           VARCHAR(10)  NULL,
  saldo_aktif  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_user),
  UNIQUE KEY uq_users_no_hp (no_hp),
  KEY idx_users_unit_role (id_unit, role),
  CONSTRAINT fk_users_unit FOREIGN KEY (id_unit)
    REFERENCES bank_sampah_unit (id_unit)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 3. kategori_sampah : master jenis sampah + harga per kg
-- ------------------------------------------------------------
CREATE TABLE kategori_sampah (
  id_kategori    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama_sampah    VARCHAR(100) NOT NULL,
  jenis_kategori VARCHAR(30)  NOT NULL,
  harga_per_kg   DECIMAL(10,2) NOT NULL,
  satuan         VARCHAR(10)  NOT NULL DEFAULT 'kg',
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id_kategori)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 4. transaksi_setor : header setoran warga (mutasi KREDIT)
-- ------------------------------------------------------------
CREATE TABLE transaksi_setor (
  id_setor       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_warga       INT UNSIGNED NOT NULL,
  id_petugas     INT UNSIGNED NOT NULL,
  id_unit        INT UNSIGNED NOT NULL,           -- lokasi setor: BSU RW / Bank Utama
  tanggal_setor  DATETIME     NOT NULL,
  total_berat_kg DECIMAL(10,2) NOT NULL,
  total_rupiah   DECIMAL(12,2) NOT NULL,
  saldo_setelah  DECIMAL(12,2) NOT NULL,
  catatan        VARCHAR(255) NULL,
  PRIMARY KEY (id_setor),
  KEY idx_setor_warga_tgl (id_warga, tanggal_setor),
  KEY idx_setor_unit_tgl (id_unit, tanggal_setor),
  CONSTRAINT fk_setor_warga   FOREIGN KEY (id_warga)   REFERENCES users (id_user)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_setor_petugas FOREIGN KEY (id_petugas) REFERENCES users (id_user)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_setor_unit    FOREIGN KEY (id_unit)    REFERENCES bank_sampah_unit (id_unit)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 5. detail_setor : rincian item sampah per setoran
--    harga_satuan = SNAPSHOT harga saat transaksi
-- ------------------------------------------------------------
CREATE TABLE detail_setor (
  id_detail       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_setor        INT UNSIGNED NOT NULL,
  id_kategori     INT UNSIGNED NOT NULL,
  berat_kg        DECIMAL(10,2) NOT NULL,
  harga_satuan    DECIMAL(10,2) NOT NULL,
  subtotal_rupiah DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id_detail),
  KEY idx_detail_setor (id_setor),
  KEY idx_detail_kategori (id_kategori),
  CONSTRAINT fk_detail_setor    FOREIGN KEY (id_setor)    REFERENCES transaksi_setor (id_setor)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_detail_kategori FOREIGN KEY (id_kategori) REFERENCES kategori_sampah (id_kategori)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- 6. transaksi_tarik : penarikan saldo warga (mutasi DEBIT)
-- ------------------------------------------------------------
CREATE TABLE transaksi_tarik (
  id_tarik      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_warga      INT UNSIGNED NOT NULL,
  id_petugas    INT UNSIGNED NOT NULL,
  id_unit       INT UNSIGNED NOT NULL,            -- lokasi tarik
  tanggal_tarik DATETIME     NOT NULL,
  nominal_tarik DECIMAL(12,2) NOT NULL,
  saldo_setelah DECIMAL(12,2) NOT NULL,
  keterangan    VARCHAR(255) NULL,
  PRIMARY KEY (id_tarik),
  KEY idx_tarik_warga_tgl (id_warga, tanggal_tarik),
  KEY idx_tarik_unit_tgl (id_unit, tanggal_tarik),
  CONSTRAINT fk_tarik_warga   FOREIGN KEY (id_warga)   REFERENCES users (id_user)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_tarik_petugas FOREIGN KEY (id_petugas) REFERENCES users (id_user)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_tarik_unit    FOREIGN KEY (id_unit)    REFERENCES bank_sampah_unit (id_unit)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  DATA CONTOH (dummy) - HAPUS / GANTI sebelum dipakai sungguhan
-- ============================================================

-- Unit: 1 Bank Utama + 2 BSU RW
INSERT INTO bank_sampah_unit (id_unit, nama_unit, tipe_unit, rw, nama_ketua) VALUES
  (1, 'Bank Sampah Utama Kelurahan Binong', 'utama',   NULL, 'Ketua Bank Utama'),
  (2, 'BSU RW 01',                          'unit_rw', '01', 'Ketua RW 01'),
  (3, 'BSU RW 02',                          'unit_rw', '02', 'Ketua RW 02');

-- Akun contoh. SEMUA PIN = 123456  (ganti setelah login pertama!)
--   081200000001 = Admin Utama      (id_unit 1)
--   081200000002 = Pengurus BSU RW01 (id_unit 2)
--   081200000003 = Pengurus BSU RW02 (id_unit 3)
--   081200000011 = Warga RW01
--   081200000012 = Warga RW02
INSERT INTO users (id_user, id_unit, nama_lengkap, no_hp, pin_hash, role, rt) VALUES
  (1, 1, 'Admin Utama',          '081200000001', '$2y$10$9R62ZeUhJUNsjxOIAW5FeeBmZ/.gbMxGrxE9kPb9.XL.oVUo0BegS', 'utama', NULL),
  (2, 2, 'Pengurus BSU RW 01',   '081200000002', '$2y$10$9R62ZeUhJUNsjxOIAW5FeeBmZ/.gbMxGrxE9kPb9.XL.oVUo0BegS', 'bsu',   NULL),
  (3, 3, 'Pengurus BSU RW 02',   '081200000003', '$2y$10$9R62ZeUhJUNsjxOIAW5FeeBmZ/.gbMxGrxE9kPb9.XL.oVUo0BegS', 'bsu',   NULL),
  (4, 2, 'Warga Contoh RW 01',   '081200000011', '$2y$10$9R62ZeUhJUNsjxOIAW5FeeBmZ/.gbMxGrxE9kPb9.XL.oVUo0BegS', 'warga', '01'),
  (5, 3, 'Warga Contoh RW 02',   '081200000012', '$2y$10$9R62ZeUhJUNsjxOIAW5FeeBmZ/.gbMxGrxE9kPb9.XL.oVUo0BegS', 'warga', '02');

-- Jenis sampah + harga contoh (diambil dari contoh buku tabungan).
-- Harga resmi nanti diatur Admin Utama lewat endpoint /kategori.
INSERT INTO kategori_sampah (id_kategori, nama_sampah, jenis_kategori, harga_per_kg, satuan) VALUES
  (1, 'Arsip',    'Kertas',  1600.00, 'kg'),
  (2, 'Duplex',   'Kertas',  1600.00, 'kg'),
  (3, 'Dus',      'Kardus',  1600.00, 'kg'),
  (4, 'PE',       'Plastik', 1500.00, 'kg'),
  (5, 'Emberan',  'Plastik', 1600.00, 'kg'),
  (6, 'Kerasan',  'Plastik',  400.00, 'kg'),
  (7, 'Jelantah', 'Minyak',   200.00, 'kg'),
  (8, 'HD',       'Plastik',  900.00, 'kg');
