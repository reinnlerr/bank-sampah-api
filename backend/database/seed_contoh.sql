-- ============================================================
--  DATA CONTOH (DUMMY) - khusus percobaan & tes otomatis
--  Bukan data asli. Jangan dipakai di database yang sudah berisi
--  data warga/transaksi sungguhan.
--
--  Syarat: schema.sql sudah di-import, dan database MASIH KOSONG.
--  Jangan digabung dengan tools/buat_admin.php (ID-nya bentrok).
--
--  Catatan isi:
--   - Nama ketua, nama warga, dan nomor HP di sini karangan (placeholder).
--   - Semua akun contoh memakai PIN 123456.
--   - Harga sampah = hasil baca foto buku tabungan yang tulisan tangan,
--     bisa salah baca. BUKAN harga resmi.
-- ============================================================

USE bank_sampah;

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
