<?php
declare(strict_types=1);

/**
 * Bikin Bank Utama + akun Admin Utama pertama (sekali saja, buat pemakaian sungguhan).
 * Dijalankan dari terminal, bukan dari browser.
 *
 * Cara pakai (dari folder bank-sampah-api):
 *   php tools/buat_admin.php "Nama Admin" 081234567890 PIN [ "Nama Ketua Bank Utama" ]
 *
 * Contoh:
 *   php tools/buat_admin.php "Budi Santoso" 081234567890 482913 "Ibu Ketua"
 *
 * - PIN 4-6 digit angka. Ganti lewat /auth/ganti-pin setelah login pertama.
 * - Kalau Bank Utama sudah ada, skrip cuma menambah akun admin-nya.
 * - Pastikan schema.sql sudah di-import dan Apache/MySQL (XAMPP) menyala.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Skrip ini hanya bisa dijalankan dari terminal.');
}

require __DIR__ . '/../src/core.php';
require __DIR__ . '/../src/db.php';

date_default_timezone_set((string)config('timezone'));

$args = array_slice($argv, 1);
if (count($args) < 3) {
    fwrite(STDERR, "Cara pakai:\n  php tools/buat_admin.php \"Nama Admin\" 081234567890 PIN [\"Nama Ketua\"]\n");
    exit(1);
}

try {
    $nama = trim($args[0]);
    if ($nama === '' || mb_strlen($nama) > 100) {
        v_fail('nama', 'Nama admin wajib diisi (maksimal 100 karakter)');
    }
    $hp = normalize_hp($args[1]);
    $pin = v_pin(['pin' => $args[2]], 'pin');
    $ketua = isset($args[3]) && trim($args[3]) !== '' ? trim($args[3]) : '-';

    if (db_value('SELECT 1 FROM users WHERE no_hp = :hp', [':hp' => $hp])) {
        v_fail('no_hp', 'No. HP ini sudah terdaftar');
    }

    $idUnit = db_value("SELECT id_unit FROM bank_sampah_unit WHERE tipe_unit = 'utama' ORDER BY id_unit LIMIT 1");
    if ($idUnit === null) {
        db_run(
            "INSERT INTO bank_sampah_unit (nama_unit, tipe_unit, rw, nama_ketua) VALUES ('Bank Sampah Utama Kelurahan Binong', 'utama', NULL, :k)",
            [':k' => $ketua]
        );
        $idUnit = (int)db()->lastInsertId();
        echo "Bank Utama dibuat (id_unit $idUnit).\n";
    }

    db_run(
        "INSERT INTO users (id_unit, nama_lengkap, no_hp, pin_hash, role) VALUES (:u, :n, :hp, :ph, 'utama')",
        [':u' => (int)$idUnit, ':n' => $nama, ':hp' => $hp, ':ph' => password_hash($pin, PASSWORD_BCRYPT)]
    );
    echo "Admin Utama dibuat: $nama ($hp)\n";
    echo "Login lewat POST /auth/login dengan no_hp dan PIN tadi.\n";
} catch (ApiException $e) {
    fwrite(STDERR, 'GAGAL: ' . $e->getMessage() . "\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, 'GAGAL: ' . $e->getMessage() . "\n(Cek koneksi database di src/config.php dan pastikan schema.sql sudah di-import.)\n");
    exit(1);
}
