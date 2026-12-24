<?php
/**
 * Pengaturan backend Bank Sampah.
 * Default-nya cocok buat XAMPP (user root, tanpa password).
 * Boleh juga diisi lewat environment variable (DB_HOST, DB_NAME, dst).
 */
return [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'bank_sampah',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
    ],

    // WAJIB diganti dengan teks acak yang panjang sebelum dipakai sungguhan.
    'jwt_secret' => getenv('JWT_SECRET') ?: 'b4nkS4mp4h_B1n0ng#2026!kKnR3ll_x9Qp2Lm8Zv7W',
    'jwt_ttl'    => 60 * 60 * 12,          // token berlaku 12 jam

    'timezone'      => 'Asia/Jakarta',
    'db_utc_offset' => '+07:00',           // supaya NOW() di MySQL = WIB

    // Domain frontend yang boleh akses. '*' = semua (aman buat tahap dev).
    'cors_origin' => '*',

    // Aturan PIN warga/petugas: jumlah digit angka
    'pin_min' => 4,
    'pin_max' => 6,

    // Batas berat per item setoran (kg), buat nangkep salah ketik
    'max_berat_kg' => 10000,

    // true = pesan error asli MySQL/PHP ikut tampil di response 500 (hanya buat debug)
    'debug' => false,
];
