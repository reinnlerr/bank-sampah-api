# Contoh response API (hasil jalan asli)

Semua contoh di bawah diambil dari API yang benar-benar dijalankan, bukan ditulis tangan.
Datanya dummy (dari `database/seed_contoh.sql` ditambah beberapa transaksi percobaan), jadi angka dan tanggalnya cuma contoh.
Token dipotong biar pendek. Daftar yang panjang dipotong jadi 2 item.

Bentuk dasar semua response:

- Sukses: `{ "status": "success", "message": "...", "data": ..., "meta": ... }` (`meta` hanya ada di daftar yang berhalaman)
- Gagal: `{ "status": "error", "message": "...", "errors": { "nama_field": "pesan" } }` (`errors` hanya ada untuk 409 dan 422)
- Uang dan berat dikirim sebagai angka JSON (bukan teks). Tanggal berformat `YYYY-MM-DD HH:mm:ss` (WIB).
- Semua endpoint selain `/` dan `/auth/login` butuh header `Authorization: Bearer <token>`.

## Beda dengan tebakan di frontend

Tabel ini hasil membandingkan response asli dengan data mock di `frontend/tampilan/src/BankSampahBinong.jsx`
dan catatan `frontend/README_FRONTEND.md`. Yang kolom kanan adalah yang sebenarnya dikirim API.

| Endpoint | Tebakan frontend | Yang sebenarnya |
|---|---|---|
| `GET /rekap` | array `[{nama_sampah, berat_kg, rupiah}]` | Objek. Daftarnya di `data.per_kategori[]` dengan field `total_berat_kg` dan `total_rupiah` (ditambah `id_kategori`, `jenis_kategori`, `jumlah_transaksi`). Ada juga `data.total`, `data.periode`, `data.unit`. |
| `GET /setor/{id}` | `tanggal`, `kredit`, `items` | `tanggal_setor` dan `total_rupiah` (bukan `tanggal` dan `kredit`). `items[]` punya tambahan `id_detail` dan `jenis_kategori`. |
| `GET /riwayat` | `keterangan` selalu terisi, `berat_kg` bernilai 0 untuk tarik | `keterangan` bisa `null` (setor tanpa catatan, tarik tanpa keterangan). `berat_kg` bernilai `null` untuk tarik. Urutan sudah terbaru dulu, jadi jangan di-`reverse()` lagi. |
| `GET /nasabah` | tiap item punya `role` | Tidak ada `role` (semua isinya warga). Ada tambahan `created_at`. |
| `GET /dashboard` | dipakai juga oleh Pengurus BSU | Khusus Admin Utama. Pengurus BSU dapat 403. Field `data.total` sudah cocok dengan 6 kartu statistik di frontend. |
| `POST /auth/login` | petugas: kata sandi + kode autentikator + captcha | Hanya `{no_hp, pin}` (PIN 4 sampai 6 angka) untuk semua role. Autentikator dan captcha belum ada, menunggu keputusan ketua tim. |
| `PUT /petugas/{id}` | tombol edit petugas | Sudah ada. Body: `nama_lengkap`, `no_hp`, `id_unit` (kirim yang mau diubah saja). |

Yang sudah cocok tanpa perubahan: `GET /kategori`, `GET /unit`, body `POST /setor` dan `POST /tarik`, dan bentuk tiap baris `GET /riwayat`
(`tipe`, `arah`, `id_transaksi`, `kredit`, `debit`, `saldo_setelah`, `nama_warga`, `nama_petugas`, `id_unit`, `nama_unit`).

---

## Login dan akun

### Login

`POST /auth/login`  ->  HTTP 200

Body yang dikirim:
```json
{
  "no_hp": "081200000011",
  "pin": "123456"
}
```

Response:
```json
{
  "status": "success",
  "message": "Login berhasil",
  "data": {
    "token": "eyJhbGciOiJIUzI1NiIs...(dipotong)",
    "token_type": "Bearer",
    "expires_in": 43200,
    "user": {
      "id_user": 4,
      "id_unit": 2,
      "nama_unit": "BSU RW 01",
      "tipe_unit": "unit_rw",
      "nama_lengkap": "Warga Contoh RW 01",
      "no_hp": "081200000011",
      "role": "warga",
      "rt": "01",
      "saldo_aktif": 0,
      "created_at": "2026-12-25 19:07:15"
    }
  }
}
```

### Login gagal (PIN salah)

`POST /auth/login`  ->  HTTP 401

Body yang dikirim:
```json
{
  "no_hp": "081200000011",
  "pin": "000000"
}
```

Response:
```json
{
  "status": "error",
  "message": "No. HP atau PIN salah"
}
```

### Data akun yang sedang login

`GET /auth/me`  ->  HTTP 200

Dipakai untuk menyegarkan saldo terbaru.

Response:
```json
{
  "status": "success",
  "message": "OK",
  "data": {
    "id_user": 4,
    "id_unit": 2,
    "nama_unit": "BSU RW 01",
    "tipe_unit": "unit_rw",
    "nama_lengkap": "Warga Contoh RW 01",
    "no_hp": "081200000011",
    "role": "warga",
    "rt": "01",
    "saldo_aktif": 0,
    "created_at": "2026-12-25 19:07:15"
  }
}
```

## Katalog harga

### Daftar jenis sampah

`GET /kategori`  ->  HTTP 200

Admin Utama bisa menambah `?semua=1` untuk ikut menampilkan yang nonaktif.

Response:
```json
{
  "status": "success",
  "message": "OK",
  "data": [
    {
      "id_kategori": 3,
      "nama_sampah": "Dus",
      "jenis_kategori": "Kardus",
      "harga_per_kg": 1600,
      "satuan": "kg",
      "is_active": true,
      "updated_at": "2026-12-25 19:07:15"
    },
    {
      "id_kategori": 1,
      "nama_sampah": "Arsip",
      "jenis_kategori": "Kertas",
      "harga_per_kg": 1600,
      "satuan": "kg",
      "is_active": true,
      "updated_at": "2026-12-25 19:07:15"
    }
  ]
}
```

## Transaksi

### Catat setoran

`POST /setor`  ->  HTTP 201

Dikirim oleh Pengurus BSU. `id_unit` dan `nama_unit` = lokasi transaksi (unit petugas).

Body yang dikirim:
```json
{
  "id_warga": 4,
  "items": [
    {
      "id_kategori": 3,
      "berat_kg": 6.4
    },
    {
      "id_kategori": 1,
      "berat_kg": 2.25
    }
  ],
  "catatan": "Setoran rutin"
}
```

Response:
```json
{
  "status": "success",
  "message": "Setoran berhasil dicatat, saldo bertambah",
  "data": {
    "id_setor": 1,
    "id_warga": 4,
    "nama_warga": "Warga Contoh RW 01",
    "id_petugas": 2,
    "nama_petugas": "Pengurus BSU RW 01",
    "id_unit": 2,
    "nama_unit": "BSU RW 01",
    "unit_warga": 2,
    "tanggal_setor": "2026-12-25 19:07:15",
    "total_berat_kg": 8.65,
    "total_rupiah": 13840,
    "saldo_setelah": 13840,
    "catatan": "Setoran rutin",
    "items": [
      {
        "id_detail": 1,
        "id_kategori": 3,
        "nama_sampah": "Dus",
        "jenis_kategori": "Kardus",
        "berat_kg": 6.4,
        "harga_satuan": 1600,
        "subtotal_rupiah": 10240
      },
      {
        "id_detail": 2,
        "id_kategori": 1,
        "nama_sampah": "Arsip",
        "jenis_kategori": "Kertas",
        "berat_kg": 2.25,
        "harga_satuan": 1600,
        "subtotal_rupiah": 3600
      }
    ]
  }
}
```

### Catat penarikan

`POST /tarik`  ->  HTTP 201

Body yang dikirim:
```json
{
  "id_warga": 4,
  "nominal": 10000,
  "keterangan": "Tarik untuk iuran kebersihan"
}
```

Response:
```json
{
  "status": "success",
  "message": "Penarikan berhasil dicatat, saldo berkurang",
  "data": {
    "id_tarik": 1,
    "id_warga": 4,
    "nama_warga": "Warga Contoh RW 01",
    "id_petugas": 2,
    "nama_petugas": "Pengurus BSU RW 01",
    "id_unit": 2,
    "nama_unit": "BSU RW 01",
    "tanggal_tarik": "2026-12-25 19:07:15",
    "nominal_tarik": 10000,
    "saldo_setelah": 8490,
    "keterangan": "Tarik untuk iuran kebersihan"
  }
}
```

### Penarikan melebihi saldo

`POST /tarik`  ->  HTTP 422

Body yang dikirim:
```json
{
  "id_warga": 4,
  "nominal": 99999999
}
```

Response:
```json
{
  "status": "error",
  "message": "Saldo tidak cukup. Saldo saat ini Rp 8.490",
  "errors": {
    "nominal": "Saldo tidak cukup",
    "saldo_aktif": 8490
  }
}
```

### Setoran tanpa item

`POST /setor`  ->  HTTP 422

Body yang dikirim:
```json
{
  "id_warga": 4,
  "items": []
}
```

Response:
```json
{
  "status": "error",
  "message": "items wajib diisi minimal 1 item",
  "errors": {
    "items": "items wajib diisi minimal 1 item"
  }
}
```

### Rincian satu setoran

`GET /setor/1`  ->  HTTP 200

Warga hanya boleh membuka setorannya sendiri. Pengurus BSU hanya setoran unitnya.

Response:
```json
{
  "status": "success",
  "message": "OK",
  "data": {
    "id_setor": 1,
    "id_warga": 4,
    "nama_warga": "Warga Contoh RW 01",
    "id_petugas": 2,
    "nama_petugas": "Pengurus BSU RW 01",
    "id_unit": 2,
    "nama_unit": "BSU RW 01",
    "unit_warga": 2,
    "tanggal_setor": "2026-12-25 19:07:15",
    "total_berat_kg": 8.65,
    "total_rupiah": 13840,
    "saldo_setelah": 13840,
    "catatan": "Setoran rutin",
    "items": [
      {
        "id_detail": 1,
        "id_kategori": 3,
        "nama_sampah": "Dus",
        "jenis_kategori": "Kardus",
        "berat_kg": 6.4,
        "harga_satuan": 1600,
        "subtotal_rupiah": 10240
      },
      {
        "id_detail": 2,
        "id_kategori": 1,
        "nama_sampah": "Arsip",
        "jenis_kategori": "Kertas",
        "berat_kg": 2.25,
        "harga_satuan": 1600,
        "subtotal_rupiah": 3600
      }
    ]
  }
}
```

## Riwayat

### Riwayat mutasi (sisi warga)

`GET /riwayat?limit=3`  ->  HTTP 200

Setor dan tarik digabung. Kunci unik satu baris adalah `tipe` + `id_transaksi`, karena nomor setor dan tarik berasal dari tabel berbeda.

Response:
```json
{
  "status": "success",
  "message": "OK",
  "data": [
    {
      "tipe": "tarik",
      "arah": "debit",
      "id_transaksi": 1,
      "tanggal": "2026-12-25 19:07:15",
      "keterangan": "Tarik untuk iuran kebersihan",
      "berat_kg": null,
      "kredit": 0,
      "debit": 10000,
      "saldo_setelah": 8490,
      "id_warga": 4,
      "nama_warga": "Warga Contoh RW 01",
      "id_petugas": 2,
      "nama_petugas": "Pengurus BSU RW 01",
      "id_unit": 2,
      "nama_unit": "BSU RW 01"
    },
    {
      "tipe": "setor",
      "arah": "kredit",
      "id_transaksi": 2,
      "tanggal": "2026-12-25 19:07:15",
      "keterangan": null,
      "berat_kg": 3.1,
      "kredit": 4650,
      "debit": 0,
      "saldo_setelah": 18490,
      "id_warga": 4,
      "nama_warga": "Warga Contoh RW 01",
      "id_petugas": 2,
      "nama_petugas": "Pengurus BSU RW 01",
      "id_unit": 2,
      "nama_unit": "BSU RW 01"
    }
  ],
  "meta": {
    "page": 1,
    "limit": 3,
    "total": 3,
    "total_pages": 1
  }
}
```

### Riwayat dengan filter (sisi petugas)

`GET /riwayat?id_warga=4&tipe=setor&limit=2`  ->  HTTP 200

Filter yang tersedia: `id_warga`, `id_unit`, `dari`, `sampai`, `tipe` (setor atau tarik), `page`, `limit`.

Response:
```json
{
  "status": "success",
  "message": "OK",
  "data": [
    {
      "tipe": "setor",
      "arah": "kredit",
      "id_transaksi": 2,
      "tanggal": "2026-12-25 19:07:15",
      "keterangan": null,
      "berat_kg": 3.1,
      "kredit": 4650,
      "debit": 0,
      "saldo_setelah": 18490,
      "id_warga": 4,
      "nama_warga": "Warga Contoh RW 01",
      "id_petugas": 2,
      "nama_petugas": "Pengurus BSU RW 01",
      "id_unit": 2,
      "nama_unit": "BSU RW 01"
    },
    {
      "tipe": "setor",
      "arah": "kredit",
      "id_transaksi": 1,
      "tanggal": "2026-12-25 19:07:15",
      "keterangan": "Setoran rutin",
      "berat_kg": 8.65,
      "kredit": 13840,
      "debit": 0,
      "saldo_setelah": 13840,
      "id_warga": 4,
      "nama_warga": "Warga Contoh RW 01",
      "id_petugas": 2,
      "nama_petugas": "Pengurus BSU RW 01",
      "id_unit": 2,
      "nama_unit": "BSU RW 01"
    }
  ],
  "meta": {
    "page": 1,
    "limit": 2,
    "total": 2,
    "total_pages": 1
  }
}
```

## Laporan

### Rekap per jenis sampah

`GET /rekap`  ->  HTTP 200

Pengurus BSU otomatis hanya unitnya. Admin bisa pilih `?id_unit=`. Tanpa `dari` dan `sampai`, periodenya tanggal 1 bulan ini sampai hari ini.

Response:
```json
{
  "status": "success",
  "message": "OK",
  "data": {
    "periode": {
      "dari": "2026-12-01",
      "sampai": "2026-12-25"
    },
    "unit": {
      "id_unit": 2,
      "nama_unit": "BSU RW 01"
    },
    "per_kategori": [
      {
        "id_kategori": 3,
        "nama_sampah": "Dus",
        "jenis_kategori": "Kardus",
        "total_berat_kg": 6.4,
        "total_rupiah": 10240,
        "jumlah_transaksi": 1
      },
      {
        "id_kategori": 1,
        "nama_sampah": "Arsip",
        "jenis_kategori": "Kertas",
        "total_berat_kg": 2.25,
        "total_rupiah": 3600,
        "jumlah_transaksi": 1
      }
    ],
    "total": {
      "jumlah_transaksi_setor": 2,
      "total_berat_kg": 11.75,
      "total_setor_rupiah": 18490,
      "jumlah_transaksi_tarik": 1,
      "total_tarik_rupiah": 10000
    }
  }
}
```

### Rekap dalam bentuk CSV

`GET /rekap?format=csv`  ->  HTTP 200

Dikirim sebagai file (`Content-Type: text/csv`, `Content-Disposition: attachment`), pemisah titik-koma, diawali BOM supaya Excel membacanya benar.
Karena butuh header `Authorization`, di frontend ambil dengan `fetch` lalu jadikan `Blob`, jangan dibuka lewat link biasa.

```
"Rekap Bank Sampah Kelurahan Binong"
Unit;"BSU RW 01"
Periode;"2026-12-01 s/d 2026-12-25"

Jenis;"Nama Sampah";"Total Berat (kg)";"Total Rupiah";"Jumlah Transaksi"
Kardus;Dus;6.4;10240;1
Kertas;Arsip;2.25;3600;1
Plastik;PE;3.1;4650;1
"TOTAL SETOR";;11.75;18490;2
"TOTAL TARIK";;;10000;1
```

### Dasbor Admin Utama

`GET /dashboard`  ->  HTTP 200

Hanya Admin Utama.

Response:
```json
{
  "status": "success",
  "message": "OK",
  "data": {
    "total": {
      "jumlah_warga": 2,
      "jumlah_bsu_aktif": 2,
      "total_saldo_warga": 8490,
      "total_berat_kg": 11.75,
      "total_setor_rupiah": 18490,
      "total_tarik_rupiah": 10000
    },
    "bulan_ini": {
      "jumlah_transaksi_setor": 2,
      "total_berat_kg": 11.75,
      "total_setor_rupiah": 18490
    },
    "per_unit": [
      {
        "id_unit": 1,
        "nama_unit": "Bank Sampah Utama Kelurahan Binong",
        "tipe_unit": "utama",
        "jumlah_warga": 0,
        "total_berat_kg": 0,
        "total_setor_rupiah": 0,
        "berat_bulan_ini": 0
      },
      {
        "id_unit": 2,
        "nama_unit": "BSU RW 01",
        "tipe_unit": "unit_rw",
        "jumlah_warga": 1,
        "total_berat_kg": 11.75,
        "total_setor_rupiah": 18490,
        "berat_bulan_ini": 11.75
      }
    ]
  }
}
```

### Dasbor untuk Pengurus BSU (saat ini ditolak)

`GET /dashboard`  ->  HTTP 403

Response:
```json
{
  "status": "error",
  "message": "Akses ditolak untuk role \"bsu\""
}
```

## Nasabah dan petugas

### Daftar nasabah

`GET /nasabah?limit=2`  ->  HTTP 200

Parameter: `q`, `id_unit`, `page`, `limit`. Pengurus BSU otomatis hanya unitnya.

Response:
```json
{
  "status": "success",
  "message": "OK",
  "data": [
    {
      "id_user": 4,
      "id_unit": 2,
      "nama_unit": "BSU RW 01",
      "nama_lengkap": "Warga Contoh RW 01",
      "no_hp": "081200000011",
      "rt": "01",
      "saldo_aktif": 8490,
      "created_at": "2026-12-25 19:07:15"
    }
  ],
  "meta": {
    "page": 1,
    "limit": 2,
    "total": 1,
    "total_pages": 1
  }
}
```

### Tambah petugas

`POST /petugas`  ->  HTTP 201

Role ditentukan otomatis dari tipe unit (unit utama jadi `utama`, unit RW jadi `bsu`).

Body yang dikirim:
```json
{
  "nama_lengkap": "Petugas Contoh",
  "no_hp": "081200000099",
  "pin": "123456",
  "id_unit": 3
}
```

Response:
```json
{
  "status": "success",
  "message": "Akun petugas dibuat",
  "data": {
    "id_user": 6,
    "id_unit": 3,
    "nama_unit": "BSU RW 02",
    "tipe_unit": "unit_rw",
    "nama_lengkap": "Petugas Contoh",
    "no_hp": "081200000099",
    "role": "bsu",
    "rt": null,
    "saldo_aktif": 0,
    "created_at": "2026-12-25 19:07:16"
  }
}
```

### Edit petugas

`PUT /petugas/6`  ->  HTTP 200

Kirim hanya field yang mau diubah. Pindah unit ikut mengubah role. Admin tidak boleh memindahkan akunnya sendiri.

Body yang dikirim:
```json
{
  "nama_lengkap": "Petugas Contoh Baru",
  "id_unit": 2
}
```

Response:
```json
{
  "status": "success",
  "message": "Data petugas diperbarui",
  "data": {
    "id_user": 6,
    "id_unit": 2,
    "nama_unit": "BSU RW 01",
    "tipe_unit": "unit_rw",
    "nama_lengkap": "Petugas Contoh Baru",
    "no_hp": "081200000099",
    "role": "bsu",
    "rt": null,
    "saldo_aktif": 0,
    "created_at": "2026-12-25 19:07:16"
  }
}
```

## Contoh error

### Belum login (401)

`GET /auth/me`  ->  HTTP 401

Response:
```json
{
  "status": "error",
  "message": "Belum login. Kirim header: Authorization: Bearer <token>"
}
```

### Role tidak boleh (403)

`GET /unit`  ->  HTTP 403

Response:
```json
{
  "status": "error",
  "message": "Akses ditolak untuk role \"warga\""
}
```

### Data tidak ada, atau bukan milik unit itu (404)

`GET /setor/999999`  ->  HTTP 404

Response:
```json
{
  "status": "error",
  "message": "Setoran tidak ditemukan"
}
```

### Data kembar (409)

`PUT /petugas/6`  ->  HTTP 409

Body yang dikirim:
```json
{
  "no_hp": "081200000001"
}
```

Response:
```json
{
  "status": "error",
  "message": "No. HP sudah dipakai akun lain",
  "errors": {
    "no_hp": "No. HP sudah dipakai akun lain"
  }
}
```
