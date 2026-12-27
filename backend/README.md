# API Bank Sampah Kelurahan Binong

Backend PHP (tanpa framework) + MySQL untuk sistem Bank Sampah multi-tier: **Warga**, **Pengurus BSU (RW)**, dan **Admin Utama (Kelurahan)**. Dibuat mengikuti ERD 6 tabel, Use Case, dan Activity Diagram dari tim.

## Isi folder

```
bank-sampah-api/
├── database/
│   ├── schema.sql           <- struktur database + 6 tabel (TANPA data)
│   └── seed_contoh.sql      <- data dummy, khusus percobaan/tes
├── public/                  <- folder yang diakses lewat URL
│   ├── index.php            <- pintu masuk semua request
│   └── .htaccess            <- URL bersih + header Authorization
├── src/                     <- kode (config, router, auth, handler per fitur)
│   ├── config.php           <- pengaturan bawaan (ikut GitHub, JANGAN isi rahasia asli di sini)
│   ├── config.local.example.php <- contoh pengaturan lokal
│   ├── config.local.php     <- punya lo sendiri, rahasia asli di sini (TIDAK ikut GitHub)
│   └── handlers/            <- auth, kategori, unit, nasabah, transaksi, laporan
├── docs/CONTOH_RESPONSE.md  <- contoh response JSON asli tiap endpoint (buat frontend)
├── tools/buat_admin.php     <- bikin Bank Utama + admin pertama (lewat terminal)
├── tests/smoke_test.php     <- tes otomatis (untuk database percobaan)
└── .gitignore               <- mencegah config.local.php dan export database ikut ke GitHub
```

## Cara jalanin di XAMPP

1. Taruh folder `bank-sampah-api` di `C:\xampp\htdocs\`.
2. Nyalakan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `database/schema.sql` → Go.
   File ini cuma bikin database `bank_sampah` + 6 tabel kosong, dan aman di-import ulang (tidak menghapus data yang sudah ada).
4. Isi data awal, **pilih salah satu**:
   - **Dipakai sungguhan** → bikin Bank Utama + admin pertama lewat terminal (di VS Code: Terminal → New Terminal, lalu `cd` ke folder project):
     ```
     php tools/buat_admin.php "Nama Admin" 081234567890 PIN
     ```
     PIN 4–6 digit angka. (Kalau pakai PowerShell dan path PHP ada spasinya, awali dengan `&` dan pakai tanda kutip.) Data lain (unit RW, petugas, warga, jenis sampah + harga resmi) diisi lewat API.
   - **Cuma coba-coba / tes** → import `database/seed_contoh.sql` (akun dan harga dummy, lihat tabel di bawah). Jangan digabung dengan cara di atas.
5. Pengaturan. Default XAMPP (user `root`, password kosong) sudah cocok, jadi untuk percobaan di laptop kamu boleh lewati langkah ini.
   Kalau mau mengganti `jwt_secret` atau password database, **jangan edit `src/config.php`** (file itu ikut ke GitHub dan bisa dibaca orang).
   Salin `src/config.local.example.php` jadi `src/config.local.php`, lalu isi di sana. File itu di-ignore git, dan isinya menimpa `config.php`.
   Bikin `jwt_secret` acak dengan: `php -r "echo bin2hex(random_bytes(32));"`.
6. Buka `http://localhost/bank-sampah-api/public/` di browser. Kalau muncul `"database":"terhubung"`, berarti jalan.

Base URL API: `http://localhost/bank-sampah-api/public`

Tes otomatis (opsional). **Jalankan hanya di database percobaan** (`schema.sql` + `seed_contoh.sql`), jangan di database berisi data asli, karena tes ini membuat nasabah, kategori, unit, dan transaksi baru:

```
php tests/smoke_test.php http://localhost/bank-sampah-api/public
```

Mau reset database percobaan? Di phpMyAdmin pilih `bank_sampah` → Operations → **Drop the database**, lalu import `schema.sql` dan `seed_contoh.sql` lagi.

## Akun contoh (hanya kalau `seed_contoh.sql` di-import; semua PIN `123456`)

| No. HP         | Role          | Unit                |
|----------------|---------------|---------------------|
| 081200000001   | Admin Utama   | Bank Utama          |
| 081200000002   | Pengurus BSU  | BSU RW 01           |
| 081200000003   | Pengurus BSU  | BSU RW 02           |
| 081200000011   | Warga         | RW 01               |
| 081200000012   | Warga         | RW 02               |

Nama dan nomor HP di tabel itu karangan. Harga sampah di `seed_contoh.sql` hasil baca foto buku tabungan tulisan tangan, jadi bisa salah dan **bukan harga resmi**. Harga resmi diatur Admin lewat `/kategori`.

## Format request & response

Semua pakai JSON. Setelah login, kirim token di setiap request:

```
Authorization: Bearer <token>
```

Sukses:
```json
{ "status": "success", "message": "OK", "data": { ... }, "meta": { "page": 1, "limit": 20, "total": 57, "total_pages": 3 } }
```
Gagal:
```json
{ "status": "error", "message": "Saldo tidak cukup. Saldo saat ini Rp 4.000", "errors": { "nominal": "Saldo tidak cukup" } }
```
Kode HTTP: `200/201` sukses, `400` JSON rusak, `401` belum login/token salah, `403` tidak punya hak, `404` tidak ketemu, `409` data kembar, `422` input tidak valid, `500` error server.

Catatan untuk frontend: kirim **PIN sebagai string** (`"012345"`, bukan angka) supaya angka 0 di depan tidak hilang. Berat boleh `1.9`, `"1.9"`, atau `"1,9"` (maksimal 2 angka di belakang koma). Semua angka uang/berat di response berupa number.

## Daftar endpoint

Role: **W** = warga, **B** = pengurus BSU, **A** = Admin Utama.

| Method | Path | Role | Fungsi |
|---|---|---|---|
| GET | `/` | publik | cek API & database |
| POST | `/auth/login` | publik | `{no_hp, pin}` → token + data user |
| GET | `/auth/me` | W B A | profil + **saldo terbaru** |
| POST | `/auth/ganti-pin` | W B A | `{pin_lama, pin_baru}` |
| GET | `/kategori` | W B A | katalog harga sampah (Admin: `?semua=1` ikut yang nonaktif) |
| POST | `/kategori` | A | `{nama_sampah, jenis_kategori, harga_per_kg, satuan?}` |
| PUT | `/kategori/{id}` | A | ubah nama/jenis/harga/`is_active` |
| GET | `/unit` | A | daftar unit + jumlah warga |
| POST | `/unit` | A | `{nama_unit, rw, nama_ketua}` (tipe selalu `unit_rw`) |
| PUT | `/unit/{id}` | A | ubah data / `status_aktif` |
| GET | `/petugas` | A | daftar akun petugas |
| POST | `/petugas` | A | `{nama_lengkap, no_hp, pin, id_unit}` (role otomatis dari tipe unit) |
| PUT | `/petugas/{id}` | A | ubah `nama_lengkap`, `no_hp`, `id_unit` (kirim yang mau diubah saja). Pindah unit ikut mengubah role. Akun sendiri tidak boleh dipindah unit |
| POST | `/petugas/{id}/reset-pin` | A | `{pin_baru}` |
| GET | `/nasabah` | B A | `?q=&id_unit=&page=&limit=` |
| POST | `/nasabah` | B A | `{nama_lengkap, no_hp, pin, rt?, id_unit?}` |
| GET | `/nasabah/{id}` | B A | detail + saldo |
| PUT | `/nasabah/{id}` | B A | ubah nama/no_hp/rt (`id_unit` hanya Admin) |
| POST | `/nasabah/{id}/reset-pin` | B A | `{pin_baru}` |
| POST | `/setor` | B A | catat setor sampah (lihat contoh) |
| POST | `/tarik` | B A | catat tarik saldo (lihat contoh) |
| GET | `/setor/{id}` | W B A | detail satu setoran + item |
| GET | `/riwayat` | W B A | mutasi kredit/debit gabungan (lihat bawah) |
| GET | `/rekap` | B A | rekap per jenis sampah, `?dari=&sampai=&id_unit=&format=json\|csv` |
| GET | `/dashboard` | A | ringkasan transparansi kelurahan |

### Contoh: setor sampah

`POST /setor`
```json
{
  "id_warga": 4,
  "items": [
    { "id_kategori": 1, "berat_kg": 1.90 },
    { "id_kategori": 3, "berat_kg": "0,95" }
  ],
  "catatan": "opsional"
}
```
Server mengambil harga kategori saat itu (disimpan sebagai `harga_satuan` = snapshot), menghitung subtotal tiap item, menambah `saldo_aktif`, dan mengembalikan `saldo_setelah`.

### Contoh: tarik saldo

`POST /tarik`
```json
{ "id_warga": 4, "nominal": 5000, "keterangan": "opsional" }
```
Kalau `nominal` lebih besar dari saldo → `422 Saldo tidak cukup` dan saldo tidak berubah.

### Riwayat mutasi

`GET /riwayat` menggabungkan setor (kredit) dan tarik (debit), terbaru di atas. Setiap baris punya `tipe`, `arah`, `kredit`, `debit`, `saldo_setelah` (mirip kolom buku tabungan).
Filter opsional: `id_warga`, `id_unit` (Admin), `dari`, `sampai` (`YYYY-MM-DD`), `tipe=setor|tarik`, `page`, `limit`.
- Warga: selalu hanya riwayatnya sendiri.
- Pengurus BSU tanpa `id_warga`: semua transaksi yang terjadi di unitnya.

Contoh response JSON asli untuk tiap endpoint ada di [`docs/CONTOH_RESPONSE.md`](docs/CONTOH_RESPONSE.md).

## Aturan yang sudah diterapkan

- **Saldo aman**: setor/tarik dijalankan dalam DB transaction dan baris warga dikunci (`SELECT ... FOR UPDATE`). Sudah dites 10 request bersamaan ke warga yang sama: saldo tetap pas, tidak pernah minus.
- **Uang dihitung pakai bilangan bulat (sen)**, bukan float, jadi tidak ada selisih pembulatan. Pembulatan subtotal: ke sen terdekat.
- **Harga snapshot**: ganti harga sampah tidak mengubah transaksi lama.
- **Lokasi transaksi** (`id_unit` di setor/tarik) = unit tempat petugas bertugas (Admin → Bank Utama).
- PIN disimpan sebagai hash bcrypt. Token login berlaku 12 jam.
- Kategori yang dinonaktifkan tidak bisa dipakai setor baru, tapi riwayat lamanya tetap utuh.
- Unit yang dinonaktifkan: pengurus BSU-nya tidak bisa login/akses.

## Asumsi yang perlu dikonfirmasi ke tim

1. **Pembatasan antar-RW**: Pengurus BSU hanya boleh mengurus warga yang terdaftar di unitnya sendiri. Admin Utama boleh semua. (Belum ada jawaban pasti dari Bu Ketua; kalau ternyata boleh lintas RW, cukup ubah fungsi `load_warga_for_staff` di `src/handlers/nasabah.php`.)
2. **Setoran BSU → Bank Utama + verifikasi**: ditunda, sesuai kesepakatan (ERD belum punya tabelnya). Untuk sementara pakai `/rekap` per unit.
3. **Pendaftaran warga** dilakukan Pengurus BSU / Admin (PIN awal dari mereka). Warga bisa ganti PIN sendiri lewat `/auth/ganti-pin`.
4. **PIN 4–6 digit angka** (atur di `src/config.php`).
5. **Export laporan DLH**: baru berupa rekap per jenis sampah (JSON atau CSV pemisah `;`). Format kolom resmi DLH menunggu konfirmasi.
6. **Transaksi tidak bisa diedit/dihapus lewat API**, supaya saldo tidak kacau. Kalau salah input, nanti dibuat fitur koreksi terpisah.

## Kalau ada masalah

- `"database":"GAGAL terhubung"` → cek user/password/nama database di `src/config.php` (atau `src/config.local.php` kalau ada), dan pastikan MySQL di XAMPP nyala.
- Login berhasil tapi request berikutnya `401` → header `Authorization` tidak sampai. Pastikan `mod_rewrite` aktif dan file `public/.htaccess` terbaca. Alternatif: panggil lewat `.../public/index.php/auth/me`.
- Error 500 dan penyebabnya tidak jelas → set `'debug' => true` di `src/config.local.php` sementara, lihat field `debug` di response (matikan lagi setelah selesai).
- Frontend beda port kena error CORS → atur `'cors_origin'` di `src/config.php` (atau `src/config.local.php`).

## Yang belum ada

Pembatasan percobaan login (rate limit), edit/koreksi transaksi, tabel & alur setoran BSU → Bank Utama, dan HTTPS (wajib kalau nanti dipasang online).
