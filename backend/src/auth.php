<?php
declare(strict_types=1);

/** Login, token, dan cek hak akses (role). */

const USER_SELECT = 'SELECT u.id_user, u.id_unit, b.nama_unit, b.tipe_unit, b.rw, b.status_aktif AS unit_aktif,
                            u.nama_lengkap, u.no_hp, u.role, u.rt, u.saldo_aktif, u.created_at
                     FROM users u
                     JOIN bank_sampah_unit b ON b.id_unit = u.id_unit';

function user_find(int $id): ?array
{
    return db_one(USER_SELECT . ' WHERE u.id_user = :id', [':id' => $id]);
}

/** Bentuk user yang aman dikirim ke frontend (tanpa pin_hash). */
function user_public(array $u): array
{
    return [
        'id_user'      => (int)$u['id_user'],
        'id_unit'      => (int)$u['id_unit'],
        'nama_unit'    => $u['nama_unit'],
        'tipe_unit'    => $u['tipe_unit'],
        'nama_lengkap' => $u['nama_lengkap'],
        'no_hp'        => $u['no_hp'],
        'role'         => $u['role'],
        'rt'           => $u['rt'],
        'saldo_aktif'  => (float)$u['saldo_aktif'],
        'created_at'   => $u['created_at'],
    ];
}

function assert_unit_active(array $u): void
{
    if ($u['role'] === 'bsu' && (int)$u['unit_aktif'] !== 1) {
        throw new ApiException(403, 'Unit bank sampah Anda sedang nonaktif');
    }
}

function bearer_token(): ?string
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
    if (!$h && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strtolower((string)$k) === 'authorization') {
                $h = $v;
            }
        }
    }
    if ($h && preg_match('/^Bearer\s+(\S+)$/i', trim((string)$h), $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Wajib login. $roles = daftar role yang boleh, atau ['*'] untuk semua yang sudah login.
 * Return: data user yang sedang login.
 */
function auth_require(array $roles): array
{
    $token = bearer_token();
    if ($token === null) {
        throw new ApiException(401, 'Belum login. Kirim header: Authorization: Bearer <token>');
    }
    $payload = jwt_decode($token);
    $user = user_find((int)($payload['sub'] ?? 0));
    if (!$user) {
        throw new ApiException(401, 'Akun tidak ditemukan, silakan login ulang');
    }
    if (!in_array('*', $roles, true) && !in_array($user['role'], $roles, true)) {
        throw new ApiException(403, 'Akses ditolak untuk role "' . $user['role'] . '"');
    }
    assert_unit_active($user);
    return $user;
}

/** Simpan PIN baru (di-hash pakai bcrypt). */
function user_set_pin(int $idUser, string $pin): void
{
    db_run('UPDATE users SET pin_hash = :h WHERE id_user = :id', [
        ':h'  => password_hash($pin, PASSWORD_BCRYPT),
        ':id' => $idUser,
    ]);
}
