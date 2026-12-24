# Frontend Bank Sampah Kelurahan Binong

Catatan untuk tim backend, per 24 Desember 2026.

**Status:** prototipe tampilan dengan data contoh. Belum memanggil API, belum diuji menyeluruh di browser, dan belum siap dipakai warga.

## Menjalankan

React (Vite), Tailwind CSS v4, lucide-react. Seluruh kode ada di `BankSampahBinong.jsx`.

```bash
npm install lucide-react tailwindcss @tailwindcss/vite
npm run dev
```

Tambahkan plugin `tailwindcss()` di `vite.config.js`, isi `src/index.css` dengan `@import "tailwindcss";`, lalu render komponen `App` dari file tersebut.

## Akun contoh (hanya mock, hapus sebelum produksi)

| Peran | No. HP | PIN / kata sandi | Kode autentikator |
|---|---|---|---|
| Admin Utama | 081200000001 | Petugas#Binong2026 | 000000 |
| Pengurus BSU RW 01 / 02 | 081200000002 / 081200000003 | Petugas#Binong2026 | 000000 |
| Warga | 081200000011 / 081200000012 | 123456 | tidak diminta |

## Yang sudah ada di frontend

| Peran | Halaman |
|---|---|
| Warga | Beranda (saldo), riwayat, rincian setoran, katalog harga, ganti PIN |
| Pengurus BSU | Dasbor unit, setor, tarik, riwayat dan rekap CSV, katalog, kelola nasabah unit, ganti kata sandi |
| Admin Utama | Semua di atas untuk lintas unit, ditambah kelola unit, petugas, dan harga sampah |

## Perubahan yang berbeda dari README backend

| Topik | API saat ini | Frontend sekarang |
|---|---|---|
| Login petugas | No. HP + PIN 4–6 digit | No. HP + kata sandi, lalu kode 6 angka |
| Tambah dan reset petugas | `pin` / `pin_baru` | Kata sandi minimal 12 karakter |
| Captcha | Tidak ada | Ada untuk semua pengguna (contoh, tidak aman) |
| Edit petugas | Tidak ada endpoint | Sudah ada tombolnya |
| Kunci login | Tidak ada | 5 kali gagal, jeda 30 detik (hanya di browser) |
| Sesi petugas | Token 12 jam | Keluar otomatis setelah 5 menit diam (hanya di browser) |

## Yang perlu dikerjakan backend

### Wajib agar frontend ini bisa tersambung
- [ ] Kata sandi petugas dan verifikasi kode autentikator (TOTP), termasuk pendaftaran perangkat dan pemulihannya. Layar pendaftaran di frontend juga belum ada.
- [ ] Verifikasi captcha di server (misalnya Cloudflare Turnstile atau hCaptcha).
- [ ] `PUT /petugas/{id}`.
- [ ] Contoh response JSON untuk `/auth/login`, `/riwayat`, `/setor/{id}`, `/rekap`, dan `/dashboard`.

### Keamanan sebelum produksi
- [ ] Batas percobaan login di server.
- [ ] Pemeriksaan role dan unit di setiap endpoint.
- [ ] Pencabutan token saat logout, reset, atau akun dinonaktifkan.
- [ ] HTTPS, `jwt_secret` acak, `debug` mati, CORS dibatasi.
- [ ] Audit log dan kunci anti-dobel pada setor dan tarik.

### Menyusul
- [ ] Setoran BSU ke Bank Utama dan verifikasinya (ada di use case, ditunda karena belum ada tabelnya).
- [ ] Transaksi koreksi.

## Yang masih perlu dikerjakan frontend

- Lapisan API: token Bearer, penanganan 401, pagination, dan pesan error server.
- Saldo terbaru dari `/auth/me`, katalog Admin dengan `?semua=1`, dan dasbor dari `/dashboard`. Dasbor BSU masih dihitung di browser.
- Menghapus data contoh, `SANDI_DEMO`, `OTP_DEMO`, dan captcha contoh.
- Memecah kode menjadi beberapa file dan membuat riwayat berbentuk tabel kolom.

## Kontrak data yang perlu dicocokkan

- Body setor: `{ id_warga, items: [{ id_kategori, berat_kg }], catatan }` (sudah sama dengan contoh di README backend).
- Body tarik: `{ id_warga, nominal, keterangan }`.
- Riwayat: ID setor dan tarik berasal dari tabel berbeda, sehingga frontend membedakannya dengan `tipe` + `id_transaksi`. Frontend juga memakai `id_unit`.
- Rekap: frontend menebak field `nama_sampah`, `berat_kg`, `rupiah`.
- Tanggal: `YYYY-MM-DD HH:mm:ss`.

## Perlu dikonfirmasi ke ketua tim

- Cara login petugas: ikut use case (PIN) atau kata sandi dan autentikator.
- Jenis PKC di buku tabungan lama belum ada di daftar kategori.
- Harga Emberan di buku lama tampak Rp 1.800, data contoh memakai Rp 1.600.
