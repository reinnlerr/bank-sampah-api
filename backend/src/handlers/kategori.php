<?php
declare(strict_types=1);

/** Master jenis sampah + harga per kg. */

const MAX_HARGA_CENTS = 9999999999;   // DECIMAL(10,2) -> 99.999.999,99

function kategori_out(array $r): array
{
    return [
        'id_kategori'    => (int)$r['id_kategori'],
        'nama_sampah'    => $r['nama_sampah'],
        'jenis_kategori' => $r['jenis_kategori'],
        'harga_per_kg'   => (float)$r['harga_per_kg'],
        'satuan'         => $r['satuan'],
        'is_active'      => (bool)$r['is_active'],
        'updated_at'     => $r['updated_at'],
    ];
}

function kategori_fetch(int $id): ?array
{
    $r = db_one('SELECT * FROM kategori_sampah WHERE id_kategori = :id', [':id' => $id]);
    return $r ? kategori_out($r) : null;
}

/** GET /kategori : katalog harga. Admin bisa ?semua=1 untuk ikut menampilkan yang nonaktif. */
function kategori_list(array $user, array $p): void
{
    $semua = $user['role'] === 'utama' && !empty($_GET['semua']);
    $sql = 'SELECT * FROM kategori_sampah' . ($semua ? '' : ' WHERE is_active = 1') . ' ORDER BY jenis_kategori, nama_sampah';
    ok(array_map('kategori_out', db_all($sql)));
}

/** POST /kategori  {nama_sampah, jenis_kategori, harga_per_kg, satuan?} */
function kategori_create(array $user, array $p): void
{
    $b = request_body();
    $nama = (string)v_str($b, 'nama_sampah', 100);
    $jenis = (string)v_str($b, 'jenis_kategori', 30);
    $satuan = v_str($b, 'satuan', 10, false) ?? 'kg';
    $harga = parse_money_input($b['harga_per_kg'] ?? null, 'harga_per_kg', MAX_HARGA_CENTS);

    if (db_value('SELECT 1 FROM kategori_sampah WHERE nama_sampah = :n', [':n' => $nama])) {
        throw new ApiException(409, 'Nama sampah sudah ada', ['nama_sampah' => 'Nama sampah sudah ada']);
    }
    db_run(
        'INSERT INTO kategori_sampah (nama_sampah, jenis_kategori, harga_per_kg, satuan) VALUES (:n, :j, :h, :s)',
        [':n' => $nama, ':j' => $jenis, ':h' => cents_to_string($harga), ':s' => $satuan]
    );
    ok(kategori_fetch((int)db()->lastInsertId()), 'Kategori ditambahkan', 201);
}

/** PUT /kategori/{id}  (kirim field yang mau diubah saja) */
function kategori_update(array $user, array $p): void
{
    $b = request_body();
    if (!kategori_fetch($p['id'])) {
        throw new ApiException(404, 'Kategori tidak ditemukan');
    }

    $set = [];
    $par = [':id' => $p['id']];

    if (array_key_exists('nama_sampah', $b)) {
        $nama = (string)v_str($b, 'nama_sampah', 100);
        if (db_value('SELECT 1 FROM kategori_sampah WHERE nama_sampah = :n AND id_kategori <> :id', [':n' => $nama, ':id' => $p['id']])) {
            throw new ApiException(409, 'Nama sampah sudah dipakai kategori lain', ['nama_sampah' => 'Nama sampah sudah dipakai kategori lain']);
        }
        $set[] = 'nama_sampah = :n';
        $par[':n'] = $nama;
    }
    if (array_key_exists('jenis_kategori', $b)) {
        $set[] = 'jenis_kategori = :j';
        $par[':j'] = (string)v_str($b, 'jenis_kategori', 30);
    }
    if (array_key_exists('satuan', $b)) {
        $set[] = 'satuan = :s';
        $par[':s'] = (string)v_str($b, 'satuan', 10);
    }
    if (array_key_exists('harga_per_kg', $b)) {
        $set[] = 'harga_per_kg = :h';
        $par[':h'] = cents_to_string(parse_money_input($b['harga_per_kg'], 'harga_per_kg', MAX_HARGA_CENTS));
    }
    if (array_key_exists('is_active', $b)) {
        $set[] = 'is_active = :a';
        $par[':a'] = v_flag($b, 'is_active');
    }
    if (!$set) {
        throw new ApiException(422, 'Tidak ada field yang diubah');
    }

    db_run('UPDATE kategori_sampah SET ' . implode(', ', $set) . ' WHERE id_kategori = :id', $par);
    ok(kategori_fetch($p['id']), 'Kategori diperbarui');
}
