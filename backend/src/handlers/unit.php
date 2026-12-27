<?php
declare(strict_types=1);

/** Kelola unit (BSU RW) dan akun petugas. Khusus Admin Utama. */

function unit_out(array $r): array
{
    return [
        'id_unit'      => (int)$r['id_unit'],
        'nama_unit'    => $r['nama_unit'],
        'tipe_unit'    => $r['tipe_unit'],
        'rw'           => $r['rw'],
        'nama_ketua'   => $r['nama_ketua'],
        'status_aktif' => (bool)$r['status_aktif'],
        'jumlah_warga' => isset($r['jumlah_warga']) ? (int)$r['jumlah_warga'] : null,
        'created_at'   => $r['created_at'],
    ];
}

function unit_fetch(int $id): ?array
{
    return db_one(
        "SELECT b.*, (SELECT COUNT(*) FROM users u WHERE u.id_unit = b.id_unit AND u.role = 'warga') AS jumlah_warga
         FROM bank_sampah_unit b WHERE b.id_unit = :id",
        [':id' => $id]
    );
}

/** GET /unit */
function unit_list(array $user, array $p): void
{
    $rows = db_all(
        "SELECT b.*, (SELECT COUNT(*) FROM users u WHERE u.id_unit = b.id_unit AND u.role = 'warga') AS jumlah_warga
         FROM bank_sampah_unit b ORDER BY b.tipe_unit, b.rw, b.id_unit"
    );
    ok(array_map('unit_out', $rows));
}

/** POST /unit  {nama_unit, rw, nama_ketua}  -> selalu bertipe unit_rw */
function unit_create(array $user, array $p): void
{
    $b = request_body();
    $nama = (string)v_str($b, 'nama_unit', 100);
    $rw = (string)v_str($b, 'rw', 10);
    $ketua = (string)v_str($b, 'nama_ketua', 100);

    if (db_value("SELECT 1 FROM bank_sampah_unit WHERE tipe_unit = 'unit_rw' AND rw = :rw", [':rw' => $rw])) {
        throw new ApiException(409, "Unit untuk RW $rw sudah ada", ['rw' => "Unit untuk RW $rw sudah ada"]);
    }
    db_run(
        "INSERT INTO bank_sampah_unit (nama_unit, tipe_unit, rw, nama_ketua) VALUES (:n, 'unit_rw', :rw, :k)",
        [':n' => $nama, ':rw' => $rw, ':k' => $ketua]
    );
    ok(unit_out(unit_fetch((int)db()->lastInsertId())), 'Unit ditambahkan', 201);
}

/** PUT /unit/{id}  (kirim field yang mau diubah: nama_unit, rw, nama_ketua, status_aktif) */
function unit_update(array $user, array $p): void
{
    $b = request_body();
    $unit = unit_fetch($p['id']);
    if (!$unit) {
        throw new ApiException(404, 'Unit tidak ditemukan');
    }

    $set = [];
    $par = [':id' => $p['id']];
    if (array_key_exists('nama_unit', $b)) {
        $set[] = 'nama_unit = :n';
        $par[':n'] = (string)v_str($b, 'nama_unit', 100);
    }
    if (array_key_exists('rw', $b)) {
        $rw = (string)v_str($b, 'rw', 10);
        if (db_value("SELECT 1 FROM bank_sampah_unit WHERE tipe_unit = 'unit_rw' AND rw = :rw AND id_unit <> :id", [':rw' => $rw, ':id' => $p['id']])) {
            throw new ApiException(409, "Unit untuk RW $rw sudah ada", ['rw' => "Unit untuk RW $rw sudah ada"]);
        }
        $set[] = 'rw = :rw';
        $par[':rw'] = $rw;
    }
    if (array_key_exists('nama_ketua', $b)) {
        $set[] = 'nama_ketua = :k';
        $par[':k'] = (string)v_str($b, 'nama_ketua', 100);
    }
    if (array_key_exists('status_aktif', $b)) {
        $aktif = v_flag($b, 'status_aktif');
        if ($aktif === 0 && $unit['tipe_unit'] === 'utama') {
            throw new ApiException(422, 'Bank Utama tidak boleh dinonaktifkan', ['status_aktif' => 'Bank Utama tidak boleh dinonaktifkan']);
        }
        $set[] = 'status_aktif = :a';
        $par[':a'] = $aktif;
    }
    if (!$set) {
        throw new ApiException(422, 'Tidak ada field yang diubah');
    }

    db_run('UPDATE bank_sampah_unit SET ' . implode(', ', $set) . ' WHERE id_unit = :id', $par);
    ok(unit_out(unit_fetch($p['id'])), 'Unit diperbarui');
}

// ---------------------------------------------------------------
// Petugas (akun role 'bsu' dan 'utama')
// ---------------------------------------------------------------

/** GET /petugas */
function petugas_list(array $user, array $p): void
{
    $rows = db_all(USER_SELECT . " WHERE u.role IN ('utama','bsu') ORDER BY u.id_unit, u.nama_lengkap");
    ok(array_map('user_public', $rows));
}

/**
 * POST /petugas  {nama_lengkap, no_hp, pin, id_unit}
 * Role ditentukan otomatis dari tipe unit: unit utama -> 'utama', unit RW -> 'bsu'.
 */
function petugas_create(array $user, array $p): void
{
    $b = request_body();
    $nama = (string)v_str($b, 'nama_lengkap', 100);
    $hp = normalize_hp((string)v_str($b, 'no_hp', 20));
    $pin = v_pin($b, 'pin');
    $idUnit = (int)v_id($b, 'id_unit');

    $unit = db_one('SELECT id_unit, tipe_unit, status_aktif FROM bank_sampah_unit WHERE id_unit = :id', [':id' => $idUnit]);
    if (!$unit) {
        v_fail('id_unit', 'Unit tidak ditemukan');
    }
    if ((int)$unit['status_aktif'] !== 1) {
        v_fail('id_unit', 'Unit nonaktif');
    }
    if (db_value('SELECT 1 FROM users WHERE no_hp = :hp', [':hp' => $hp])) {
        throw new ApiException(409, 'No. HP sudah terdaftar', ['no_hp' => 'No. HP sudah terdaftar']);
    }

    $role = $unit['tipe_unit'] === 'utama' ? 'utama' : 'bsu';
    db_run(
        'INSERT INTO users (id_unit, nama_lengkap, no_hp, pin_hash, role) VALUES (:u, :n, :hp, :ph, :r)',
        [':u' => $idUnit, ':n' => $nama, ':hp' => $hp, ':ph' => password_hash($pin, PASSWORD_BCRYPT), ':r' => $role]
    );
    ok(user_public(user_find((int)db()->lastInsertId())), 'Akun petugas dibuat', 201);
}

/**
 * PUT /petugas/{id}  (kirim field yang mau diubah: nama_lengkap, no_hp, id_unit)
 * Khusus Admin Utama. Role ikut berubah otomatis kalau unitnya pindah
 * (unit utama -> 'utama', unit RW -> 'bsu'). PIN/kata sandi diubah lewat reset-pin.
 */
function petugas_update(array $user, array $p): void
{
    $b = request_body();
    $target = user_find($p['id']);
    if (!$target || !in_array($target['role'], ['utama', 'bsu'], true)) {
        throw new ApiException(404, 'Petugas tidak ditemukan');
    }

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
    if (array_key_exists('id_unit', $b)) {
        $idUnit = (int)v_id($b, 'id_unit');
        if ($idUnit !== (int)$target['id_unit']) {
            // Admin tidak boleh memindahkan akunnya sendiri: kalau salah pindah ke unit RW,
            // dia kehilangan hak Admin Utama dan bisa jadi tidak ada admin yang tersisa.
            if ((int)$target['id_user'] === (int)$user['id_user']) {
                throw new ApiException(422, 'Akun sendiri tidak boleh dipindah unit', ['id_unit' => 'Akun sendiri tidak boleh dipindah unit']);
            }
            $unit = db_one('SELECT id_unit, tipe_unit, status_aktif FROM bank_sampah_unit WHERE id_unit = :id', [':id' => $idUnit]);
            if (!$unit) {
                v_fail('id_unit', 'Unit tidak ditemukan');
            }
            if ((int)$unit['status_aktif'] !== 1) {
                v_fail('id_unit', 'Unit nonaktif');
            }
            $set[] = 'id_unit = :u';
            $par[':u'] = $idUnit;
            $set[] = 'role = :r';
            $par[':r'] = $unit['tipe_unit'] === 'utama' ? 'utama' : 'bsu';
        }
    }
    if (!$set) {
        throw new ApiException(422, 'Tidak ada field yang diubah');
    }

    db_run('UPDATE users SET ' . implode(', ', $set) . ' WHERE id_user = :id', $par);
    ok(user_public(user_find($p['id'])), 'Data petugas diperbarui');
}

/** POST /petugas/{id}/reset-pin  {pin_baru} */
function petugas_reset_pin(array $user, array $p): void
{
    $b = request_body();
    $pin = v_pin($b, 'pin_baru');
    $target = db_one("SELECT id_user FROM users WHERE id_user = :id AND role IN ('utama','bsu')", [':id' => $p['id']]);
    if (!$target) {
        throw new ApiException(404, 'Petugas tidak ditemukan');
    }
    user_set_pin($p['id'], $pin);
    ok(null, 'PIN petugas direset');
}
