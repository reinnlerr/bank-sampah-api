<?php
/**
 * Pengaturan backend Bank Sampah.
 * Default-nya cocok buat XAMPP (user root, tanpa password).
 *
 * File ini ikut masuk GitHub, jadi JANGAN tulis password atau secret asli di sini.
 * Taruh nilai asli di src/config.local.php (di-ignore git, contohnya ada di
 * config.local.example.php). Isi file itu menimpa nilai di bawah.
 * Boleh juga lewat environment variable (DB_HOST, DB_NAME, DB_USER, DB_PASS, JWT_SECRET).
 */
$cfg = [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'bank_sampah',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
    ],

    // Teks bawaan ini PUBLIK (ada di GitHub). Cukup buat tes di laptop.
    // Di server sungguhan WAJIB diganti lewat config.local.php atau env JWT_SECRET.
    'jwt_secret' => getenv('JWT_SECRET') ?: 'GANTI-INI-DENGAN-TEKS-ACAK-YANG-PANJANG-12345',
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

// Timpa dengan pengaturan lokal kalau ada (file ini tidak ikut ke GitHub).
$lokal = __DIR__ . '/config.local.php';
if (is_file($lokal)) {
    $cfg = array_replace_recursive($cfg, require $lokal);
}

return $cfg;
