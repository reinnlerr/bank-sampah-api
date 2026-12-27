<?php
/**
 * CONTOH pengaturan lokal. Cara pakai:
 *   1. Salin file ini jadi  src/config.local.php  (hapus kata ".example")
 *   2. Isi nilai asli di bawah
 *
 * config.local.php sudah di-ignore git (lihat backend/.gitignore), jadi tidak ikut ke GitHub.
 * Isinya menimpa nilai di config.php. Cukup tulis yang mau diganti saja.
 *
 * Bikin jwt_secret acak (jalankan di terminal, lalu salin hasilnya):
 *   php -r "echo bin2hex(random_bytes(32));"
 */
return [
    'jwt_secret' => 'ISI-DENGAN-HASIL-PERINTAH-DI-ATAS',

    // Hanya kalau database lo beda dari bawaan XAMPP:
    // 'db' => [
    //     'user' => 'bank_sampah_app',
    //     'pass' => 'password-asli',
    // ],

    // Saat sudah online, batasi ke alamat frontend saja:
    // 'cors_origin' => 'https://alamat-frontend-lo.example',
];
