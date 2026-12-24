<?php
declare(strict_types=1);

/**
 * Kelola data nasabah (warga). Boleh: Pengurus BSU & Admin Utama.
 * Aturan akses: Pengurus BSU hanya boleh mengurus warga yang terdaftar di unitnya sendiri.
 * Admin Utama boleh semua warga.
 */

function nasabah_out(array $r): array
{
    return [
        'id_user'      => (int)$r['id_user'],
        'id_unit'      => (int)$r['id_unit'],
        'nama_unit'    => $r['nama_unit'],
        'nama_lengkap' => $r['nama_lengkap'],
        'no_hp'        => $r['no_hp'],
        'rt'           => $r['rt'],
        'saldo_aktif'  => (float)$r['saldo_aktif'],
        'created_at'   => $r['created_at'],
    ];
}

/**
 * Ambil data warga + cek apakah $staff boleh mengurusnya.
 * $lock = true -> SELECT ... FOR UPDATE (dipakai di dalam transaksi, supaya saldo
 * tidak bisa diubah proses lain di saat yang sama).
 */
function load_warga_for_staff(array $staff, int $idWarga, bool $lock = false): array
{
    $row = db_one(
        "SELECT id_user, id_unit, nama_lengkap, no_hp, saldo_aktif FROM users
         WHERE id_user = :id AND role = 'warga'" . ($lock ? ' FOR UPDATE' : ''),
        [':id' => $idWarga]
    );
    if (!$row) {
        throw new ApiException(404, 'Nasabah tidak ditemukan');
    }
    if ($staff['role'] === 'bsu' && (int)$row['id_unit'] !== (int)$staff['id_unit']) {
        throw new ApiException(403, 'Nasabah ini terdaftar di unit lain');
    }
    return $row;
}

function nasabah_fetch(int $id): ?array
{
    $r = db_one(USER_SELECT . " WHERE u.id_user = :id AND u.role = 'warga'", [':id' => $id]);
    return $r ? nasabah_out($r) : null;
}

/** GET /nasabah?q=&id_unit=&page=&limit= */
function nasabah_list(array $user, array $p): void
{
    list($page, $limit, $offset) = paging();

    $where = ["u.role = 'warga'"];
    $par = [];

    if ($user['role'] === 'bsu') {
        $where[] = 'u.id_unit = :unit';
        $par[':unit'] = (int)$user['id_unit'];
    } elseif (!empty($_GET['id_unit'])) {
        $where[] = 'u.id_unit = :unit';
        $par[':unit'] = (int)$_GET['id_unit'];
    }
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $where[] = '(u.nama_lengkap LIKE :q1 OR u.no_hp LIKE :q2)';
        $par[':q1'] = $like;
        $par[':q2'] = $like;
    }
    $w = implode(' AND ', $where);

    $total = (int)db_value("SELECT COUNT(*) FROM users u WHERE $w", $par);
    $rows = db_all(
        USER_SELECT . " WHERE $w ORDER BY u.nama_lengkap, u.id_user LIMIT :lim OFFSET :off",
        $par + [':lim' => $limit, ':off' => $offset]
    );
    ok(array_map('nasabah_out', $rows), 'OK', 200, paging_meta($page, $limit, $total));
}

/** GET /nasabah/{id} */
function nasabah_detail(array $user, array $p): void
{
    load_warga_for_staff($user, $p['id']);
    ok(nasabah_fetch($p['id']));
}

/**
 * POST /nasabah  {nama_lengkap, no_hp, pin, rt?, id_unit?}
 * Pengurus BSU: warga otomatis masuk unitnya. Admin: id_unit boleh diisi (default Bank Utama).
 */
function nasabah_create(array $user, array $p): void
{
    $b = request_body();
    $nama = (string)v_str($b, 'nama_lengkap', 100);
    $hp = normalize_hp((string)v_str($b, 'no_hp', 20));
    $pin = v_pin($b, 'pin');
    $rt = v_str($b, 'rt', 10, false);

    $idUnit = v_id($b, 'id_unit', false);
    if ($user['role'] === 'bsu') {
        if ($idUnit !== null && $idUnit !== (int)$user['id_unit']) {
            throw new ApiException(403, 'Pengurus BSU hanya boleh mendaftarkan warga di unitnya sendiri');
        }
        $idUnit = (int)$user['id_unit'];
    } elseif ($idUnit === null) {
        $idUnit = (int)$user['id_unit'];
    }

    $unit = db_one('SELECT status_aktif FROM bank_sampah_unit WHERE id_unit = :id', [':id' => $idUnit]);
    if (!$unit) {
        v_fail('id_unit', 'Unit tidak ditemukan');
    }
    if ((int)$unit['status_aktif'] !== 1) {
        v_fail('id_unit', 'Unit nonaktif');
    }
    if (db_value('SELECT 1 FROM users WHERE no_hp = :hp', [':hp' => $hp])) {
        throw new ApiException(409, 'No. HP sudah terdaftar', ['no_hp' => 'No. HP sudah terdaftar']);
    }

    db_run(
        "INSERT INTO users (id_unit, nama_lengkap, no_hp, pin_hash, role, rt) VALUES (:u, :n, :hp, :ph, 'warga', :rt)",
        [':u' => $idUnit, ':n' => $nama, ':hp' => $hp, ':ph' => password_hash($pin, PASSWORD_BCRYPT), ':rt' => $rt]
    );
    ok(nasabah_fetch((int)db()->lastInsertId()), 'Nasabah didaftarkan', 201);
}

/** PUT /nasabah/{id}  (nama_lengkap, no_hp, rt, id_unit - id_unit hanya Admin) */
function nasabah_update(array $user, array $p): void
{
    $b = request_body();
    load_warga_for_staff($user, $p['id']);

    $set = [];
    $par = [':id' => $p['id']];

    if (array_key_exists('nama_lengkap', $b)) {
        $set[] = 'nama_lengkap = :n';
        $par[':n'] = (string)v_str($b, 'nama_lengkap', 100);
    }
    if (array_key_exists('no_hp', $b)) {
        $hp = normalize_hp((string)v_str($b, 'no_hp', 20));
        if (db_value('SELECT 1 FROM users WHERE no_hp = :hp AND id_user <> :id', [':hp' => $hp, ':id' => $p['id']])) {
            throw new ApiException(409, 'No. HP sudah dipakai akun lain', ['no_hp' => 'No. HP sudah dipakai akun lain']);
        }
        $set[] = 'no_hp = :hp';
        $par[':hp'] = $hp;
    }
    if (array_key_exists('rt', $b)) {
        $set[] = 'rt = :rt';
        $par[':rt'] = v_str($b, 'rt', 10, false);
    }
    if (array_key_exists('id_unit', $b)) {
        if ($user['role'] !== 'utama') {
            throw new ApiException(403, 'Hanya Admin Utama yang boleh memindahkan nasabah ke unit lain');
        }
        $idUnit = (int)v_id($b, 'id_unit');
        if (!db_value('SELECT 1 FROM bank_sampah_unit WHERE id_unit = :id', [':id' => $idUnit])) {
            v_fail('id_unit', 'Unit tidak ditemukan');
        }
        $set[] = 'id_unit = :u';
        $par[':u'] = $idUnit;
    }
    if (!$set) {
        throw new ApiException(422, 'Tidak ada field yang diubah');
    }

    db_run('UPDATE users SET ' . implode(', ', $set) . ' WHERE id_user = :id', $par);
    ok(nasabah_fetch($p['id']), 'Data nasabah diperbarui');
}

/** POST /nasabah/{id}/reset-pin  {pin_baru} */
function nasabah_reset_pin(array $user, array $p): void
{
    $b = request_body();
    $pin = v_pin($b, 'pin_baru');
    load_warga_for_staff($user, $p['id']);
    user_set_pin($p['id'], $pin);
    ok(null, 'PIN nasabah direset');
}
