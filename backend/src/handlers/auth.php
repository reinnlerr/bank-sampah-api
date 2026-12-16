<?php
declare(strict_types=1);

/** GET / : cek API & koneksi database hidup */
function api_info($user, array $p): void
{
    $dbOk = true;
    try {
        db_value('SELECT 1');
    } catch (Throwable $e) {
        $dbOk = false;
    }
    ok([
        'nama'         => 'API Bank Sampah Kelurahan Binong',
        'versi'        => '1.0.0',
        'database'     => $dbOk ? 'terhubung' : 'GAGAL terhubung (cek src/config.php)',
        'waktu_server' => date('Y-m-d H:i:s'),
    ]);
}

/** POST /auth/login  {no_hp, pin} */
function auth_login($user, array $p): void
{
    $b = request_body();
    $hp = normalize_hp((string)v_str($b, 'no_hp', 20));
    $pin = (string)v_str($b, 'pin', 20);

    $row = db_one('SELECT id_user, pin_hash FROM users WHERE no_hp = :hp', [':hp' => $hp]);

    // Kalau no_hp tidak ada, tetap hitung hash palsu supaya waktu responsnya mirip.
    $hash = $row ? $row['pin_hash'] : '$2y$10$9R62ZeUhJUNsjxOIAW5FeeBmZ/.gbMxGrxE9kPb9.XL.oVUo0BegS';
    $pinOk = password_verify($pin, $hash);
    if (!$row || !$pinOk) {
        throw new ApiException(401, 'No. HP atau PIN salah');
    }

    $u = user_find((int)$row['id_user']);
    assert_unit_active($u);

    $ttl = (int)config('jwt_ttl');
    $token = jwt_encode([
        'sub'  => (int)$u['id_user'],
        'role' => $u['role'],
        'iat'  => time(),
        'exp'  => time() + $ttl,
    ]);

    ok([
        'token'      => $token,
        'token_type' => 'Bearer',
        'expires_in' => $ttl,
        'user'       => user_public($u),
    ], 'Login berhasil');
}

/** GET /auth/me : profil + saldo terbaru user yang login */
function auth_me(array $user, array $p): void
{
    ok(user_public($user));
}

/** POST /auth/ganti-pin  {pin_lama, pin_baru} */
function auth_ganti_pin(array $user, array $p): void
{
    $b = request_body();
    $lama = (string)v_str($b, 'pin_lama', 20);
    $baru = v_pin($b, 'pin_baru');

    $hash = (string)db_value('SELECT pin_hash FROM users WHERE id_user = :id', [':id' => (int)$user['id_user']]);
    if (!password_verify($lama, $hash)) {
        throw new ApiException(422, 'PIN lama salah', ['pin_lama' => 'PIN lama salah']);
    }
    user_set_pin((int)$user['id_user'], $baru);
    ok(null, 'PIN berhasil diganti');
}
