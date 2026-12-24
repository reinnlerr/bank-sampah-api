<?php
declare(strict_types=1);

/**
 * Transaksi inti: setor sampah (KREDIT), tarik saldo (DEBIT), riwayat mutasi.
 *
 * Aturan penting:
 *  - Semua perhitungan uang pakai "sen" (integer), lihat money.php.
 *  - Setor/tarik dijalankan di dalam DB TRANSACTION + SELECT ... FOR UPDATE pada baris warga.
 *    Artinya kalau ada 2 request bersamaan untuk warga yang sama, yang kedua menunggu,
 *    jadi saldo tidak bisa "bocor" atau jadi minus.
 *  - harga_satuan di detail_setor adalah SNAPSHOT harga saat transaksi.
 */

// ---------------------------------------------------------------
// Bentuk output
// ---------------------------------------------------------------

function setor_fetch(int $id): ?array
{
    $h = db_one(
        'SELECT s.*, w.nama_lengkap AS nama_warga, w.id_unit AS unit_warga,
                p.nama_lengkap AS nama_petugas, b.nama_unit
         FROM transaksi_setor s
         JOIN users w ON w.id_user = s.id_warga
         JOIN users p ON p.id_user = s.id_petugas
         JOIN bank_sampah_unit b ON b.id_unit = s.id_unit
         WHERE s.id_setor = :id',
        [':id' => $id]
    );
    if (!$h) {
        return null;
    }
    $items = db_all(
        'SELECT d.id_detail, d.id_kategori, k.nama_sampah, k.jenis_kategori, d.berat_kg, d.harga_satuan, d.subtotal_rupiah
         FROM detail_setor d
         JOIN kategori_sampah k ON k.id_kategori = d.id_kategori
         WHERE d.id_setor = :id ORDER BY d.id_detail',
        [':id' => $id]
    );
    return [
        'id_setor'       => (int)$h['id_setor'],
        'id_warga'       => (int)$h['id_warga'],
        'nama_warga'     => $h['nama_warga'],
        'id_petugas'     => (int)$h['id_petugas'],
        'nama_petugas'   => $h['nama_petugas'],
        'id_unit'        => (int)$h['id_unit'],
        'nama_unit'      => $h['nama_unit'],
        'unit_warga'     => (int)$h['unit_warga'],
        'tanggal_setor'  => $h['tanggal_setor'],
        'total_berat_kg' => (float)$h['total_berat_kg'],
        'total_rupiah'   => (float)$h['total_rupiah'],
        'saldo_setelah'  => (float)$h['saldo_setelah'],
        'catatan'        => $h['catatan'],
        'items'          => array_map(function ($i) {
            return [
                'id_detail'       => (int)$i['id_detail'],
                'id_kategori'     => (int)$i['id_kategori'],
                'nama_sampah'     => $i['nama_sampah'],
                'jenis_kategori'  => $i['jenis_kategori'],
                'berat_kg'        => (float)$i['berat_kg'],
                'harga_satuan'    => (float)$i['harga_satuan'],
                'subtotal_rupiah' => (float)$i['subtotal_rupiah'],
            ];
        }, $items),
    ];
}

function tarik_fetch(int $id): ?array
{
    $h = db_one(
        'SELECT t.*, w.nama_lengkap AS nama_warga, p.nama_lengkap AS nama_petugas, b.nama_unit
         FROM transaksi_tarik t
         JOIN users w ON w.id_user = t.id_warga
         JOIN users p ON p.id_user = t.id_petugas
         JOIN bank_sampah_unit b ON b.id_unit = t.id_unit
         WHERE t.id_tarik = :id',
        [':id' => $id]
    );
    if (!$h) {
        return null;
    }
    return [
        'id_tarik'      => (int)$h['id_tarik'],
        'id_warga'      => (int)$h['id_warga'],
        'nama_warga'    => $h['nama_warga'],
        'id_petugas'    => (int)$h['id_petugas'],
        'nama_petugas'  => $h['nama_petugas'],
        'id_unit'       => (int)$h['id_unit'],
        'nama_unit'     => $h['nama_unit'],
        'tanggal_tarik' => $h['tanggal_tarik'],
        'nominal_tarik' => (float)$h['nominal_tarik'],
        'saldo_setelah' => (float)$h['saldo_setelah'],
        'keterangan'    => $h['keterangan'],
    ];
}

// ---------------------------------------------------------------
// POST /setor
// ---------------------------------------------------------------

/**
 * Body:
 * {
 *   "id_warga": 4,
 *   "items": [ {"id_kategori": 1, "berat_kg": 1.90}, {"id_kategori": 3, "berat_kg": "0,95"} ],
 *   "catatan": "opsional"
 * }
 */
function setor_create(array $staff, array $p): void
{
    $b = request_body();
    $idWarga = (int)v_id($b, 'id_warga');
    $catatan = v_str($b, 'catatan', 255, false);

    $items = $b['items'] ?? null;
    if (!is_array($items) || count($items) === 0) {
        v_fail('items', 'items wajib diisi minimal 1 item');
    }
    if (count($items) > 50) {
        v_fail('items', 'items maksimal 50 item per transaksi');
    }

    // Validasi semua item dulu (sebelum buka transaksi DB)
    $maxBerat = (int)round((float)config('max_berat_kg') * 100);
    $parsed = [];
    $idx = 0;
    foreach ($items as $it) {
        $label = "items[$idx]";
        if (!is_array($it)) {
            v_fail($label, "$label harus berupa objek {id_kategori, berat_kg}");
        }
        $parsed[] = [
            'id_kategori' => (int)v_id($it, 'id_kategori', true, "$label.id_kategori"),
            'berat'       => parse_money_input($it['berat_kg'] ?? null, "$label.berat_kg", $maxBerat),
        ];
        $idx++;
    }

    $idSetor = db_tx(function () use ($staff, $idWarga, $parsed, $catatan) {
        // 1. Kunci baris warga (sekaligus cek hak akses unit)
        $warga = load_warga_for_staff($staff, $idWarga, true);
        $saldoLama = cents_from_decimal_string((string)$warga['saldo_aktif']);

        // 2. Ambil harga kategori SAAT INI -> jadi snapshot
        $ids = array_values(array_unique(array_column($parsed, 'id_kategori')));
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $kat = [];
        foreach (db_all("SELECT id_kategori, nama_sampah, harga_per_kg, is_active FROM kategori_sampah WHERE id_kategori IN ($ph)", $ids) as $k) {
            $kat[(int)$k['id_kategori']] = $k;
        }

        // 3. Hitung subtotal tiap item + total
        $lines = [];
        $totalBerat = 0;
        $totalRupiah = 0;
        foreach ($parsed as $i => $it) {
            $k = $kat[$it['id_kategori']] ?? null;
            if (!$k) {
                v_fail("items[$i].id_kategori", "Kategori sampah id {$it['id_kategori']} tidak ditemukan");
            }
            if ((int)$k['is_active'] !== 1) {
                v_fail("items[$i].id_kategori", "Kategori \"{$k['nama_sampah']}\" sedang nonaktif");
            }
            $harga = cents_from_decimal_string((string)$k['harga_per_kg']);
            $sub = line_subtotal_cents($it['berat'], $harga);
            $lines[] = ['id_kategori' => $it['id_kategori'], 'berat' => $it['berat'], 'harga' => $harga, 'sub' => $sub];
            $totalBerat += $it['berat'];
            $totalRupiah += $sub;
        }
        if ($totalRupiah <= 0) {
            v_fail('items', 'Total rupiah 0, periksa berat dan harga sampah');
        }

        // 4. Saldo baru
        $saldoBaru = $saldoLama + $totalRupiah;
        if ($saldoBaru > MAX_SALDO_CENTS) {
            v_fail('items', 'Saldo melebihi batas maksimum yang bisa disimpan');
        }

        // 5. Simpan header, detail, lalu update saldo
        db_run(
            'INSERT INTO transaksi_setor (id_warga, id_petugas, id_unit, tanggal_setor, total_berat_kg, total_rupiah, saldo_setelah, catatan)
             VALUES (:w, :p, :u, NOW(), :tb, :tr, :ss, :c)',
            [
                ':w'  => $idWarga,
                ':p'  => (int)$staff['id_user'],
                ':u'  => (int)$staff['id_unit'],
                ':tb' => cents_to_string($totalBerat),
                ':tr' => cents_to_string($totalRupiah),
                ':ss' => cents_to_string($saldoBaru),
                ':c'  => $catatan,
            ]
        );
        $idSetor = (int)db()->lastInsertId();

        foreach ($lines as $l) {
            db_run(
                'INSERT INTO detail_setor (id_setor, id_kategori, berat_kg, harga_satuan, subtotal_rupiah)
                 VALUES (:s, :k, :b, :h, :t)',
                [
                    ':s' => $idSetor,
                    ':k' => $l['id_kategori'],
                    ':b' => cents_to_string($l['berat']),
                    ':h' => cents_to_string($l['harga']),
                    ':t' => cents_to_string($l['sub']),
                ]
            );
        }
        db_run('UPDATE users SET saldo_aktif = :s WHERE id_user = :id', [':s' => cents_to_string($saldoBaru), ':id' => $idWarga]);

        return $idSetor;
    });

    ok(setor_fetch($idSetor), 'Setoran berhasil dicatat, saldo bertambah', 201);
}

// ---------------------------------------------------------------
// POST /tarik
// ---------------------------------------------------------------

/** Body: { "id_warga": 4, "nominal": 5000, "keterangan": "opsional" } */
function tarik_create(array $staff, array $p): void
{
    $b = request_body();
    $idWarga = (int)v_id($b, 'id_warga');
    $nominal = parse_money_input($b['nominal'] ?? null, 'nominal', MAX_SALDO_CENTS);
    $ket = v_str($b, 'keterangan', 255, false);

    $idTarik = db_tx(function () use ($staff, $idWarga, $nominal, $ket) {
        $warga = load_warga_for_staff($staff, $idWarga, true);
        $saldoLama = cents_from_decimal_string((string)$warga['saldo_aktif']);

        // Validasi saldo cukup (sesuai Activity Diagram: "Saldo cukup? Tidak -> Tolak")
        if ($nominal > $saldoLama) {
            throw new ApiException(
                422,
                'Saldo tidak cukup. Saldo saat ini ' . format_rupiah_cents($saldoLama),
                ['nominal' => 'Saldo tidak cukup', 'saldo_aktif' => $saldoLama / 100]
            );
        }
        $saldoBaru = $saldoLama - $nominal;

        db_run(
            'INSERT INTO transaksi_tarik (id_warga, id_petugas, id_unit, tanggal_tarik, nominal_tarik, saldo_setelah, keterangan)
             VALUES (:w, :p, :u, NOW(), :n, :ss, :k)',
            [
                ':w'  => $idWarga,
                ':p'  => (int)$staff['id_user'],
                ':u'  => (int)$staff['id_unit'],
                ':n'  => cents_to_string($nominal),
                ':ss' => cents_to_string($saldoBaru),
                ':k'  => $ket,
            ]
        );
        $id = (int)db()->lastInsertId();
        db_run('UPDATE users SET saldo_aktif = :s WHERE id_user = :id', [':s' => cents_to_string($saldoBaru), ':id' => $idWarga]);
        return $id;
    });

    ok(tarik_fetch($idTarik), 'Penarikan berhasil dicatat, saldo berkurang', 201);
}

// ---------------------------------------------------------------
// GET /setor/{id}  : detail satu setoran + item-itemnya
// ---------------------------------------------------------------

function setor_detail(array $user, array $p): void
{
    $s = setor_fetch($p['id']);
    if (!$s) {
        throw new ApiException(404, 'Setoran tidak ditemukan');
    }
    if ($user['role'] === 'warga' && $s['id_warga'] !== (int)$user['id_user']) {
        throw new ApiException(403, 'Ini bukan setoran Anda');
    }
    if ($user['role'] === 'bsu' && $s['id_unit'] !== (int)$user['id_unit'] && $s['unit_warga'] !== (int)$user['id_unit']) {
        throw new ApiException(403, 'Setoran ini bukan milik unit Anda');
    }
    ok($s);
}

// ---------------------------------------------------------------
// GET /riwayat : mutasi setor (kredit) + tarik (debit) digabung
// ---------------------------------------------------------------

/**
 * Query string (semua opsional):
 *   id_warga  (petugas: riwayat satu nasabah)    id_unit (Admin: filter lokasi transaksi)
 *   dari, sampai (YYYY-MM-DD)                    tipe = setor | tarik
 *   page, limit
 * Warga selalu hanya melihat riwayatnya sendiri.
 * Pengurus BSU tanpa id_warga -> semua transaksi yang terjadi di unitnya.
 *
 * Catatan urutan: kalau setor & tarik punya detik yang sama, "tarik" dianggap lebih baru.
 */
function riwayat_list(array $user, array $p): void
{
    $q = $_GET;
    $idWarga = null;
    $idUnit = null;

    if ($user['role'] === 'warga') {
        $idWarga = (int)$user['id_user'];
    } else {
        if (isset($q['id_warga']) && $q['id_warga'] !== '') {
            $w = load_warga_for_staff($user, (int)$q['id_warga']);
            $idWarga = (int)$w['id_user'];
        } elseif ($user['role'] === 'bsu') {
            $idUnit = (int)$user['id_unit'];
        } elseif (!empty($q['id_unit'])) {
            $idUnit = (int)$q['id_unit'];
        }
    }

    $dari = v_date($q, 'dari');
    $sampai = v_date($q, 'sampai');
    $tipe = $q['tipe'] ?? '';
    if ($tipe !== '' && $tipe !== 'setor' && $tipe !== 'tarik') {
        v_fail('tipe', 'tipe harus setor atau tarik');
    }
    list($page, $limit, $offset) = paging();

    // Pembuat klausa WHERE; $s = akhiran nama parameter supaya tidak bentrok antar SELECT
    $build = function (string $a, string $dateCol, string $s) use ($idWarga, $idUnit, $dari, $sampai) {
        $w = ['1=1'];
        $pr = [];
        if ($idWarga !== null) {
            $w[] = "$a.id_warga = :w$s";
            $pr[":w$s"] = $idWarga;
        }
        if ($idUnit !== null) {
            $w[] = "$a.id_unit = :u$s";
            $pr[":u$s"] = $idUnit;
        }
        if ($dari !== null) {
            $w[] = "$a.$dateCol >= :d$s";
            $pr[":d$s"] = $dari . ' 00:00:00';
        }
        if ($sampai !== null) {
            $w[] = "$a.$dateCol < :e$s";
            $pr[":e$s"] = date('Y-m-d', strtotime($sampai . ' +1 day')) . ' 00:00:00';
        }
        return [implode(' AND ', $w), $pr];
    };

    $parts = [];
    $counts = [];
    $par = [];
    if ($tipe !== 'tarik') {
        list($w, $pr) = $build('s', 'tanggal_setor', 's');
        $parts[] = "SELECT 'setor' AS tipe, s.id_setor AS id_transaksi, s.tanggal_setor AS tanggal,
                           s.total_rupiah AS nominal, s.total_berat_kg AS berat_kg, s.saldo_setelah,
                           s.catatan AS keterangan, s.id_warga, s.id_petugas, s.id_unit
                    FROM transaksi_setor s WHERE $w";
        $counts[] = "(SELECT COUNT(*) FROM transaksi_setor s WHERE $w)";
        $par += $pr;
    }
    if ($tipe !== 'setor') {
        list($w, $pr) = $build('t', 'tanggal_tarik', 't');
        $parts[] = "SELECT 'tarik' AS tipe, t.id_tarik AS id_transaksi, t.tanggal_tarik AS tanggal,
                           t.nominal_tarik AS nominal, NULL AS berat_kg, t.saldo_setelah,
                           t.keterangan AS keterangan, t.id_warga, t.id_petugas, t.id_unit
                    FROM transaksi_tarik t WHERE $w";
        $counts[] = "(SELECT COUNT(*) FROM transaksi_tarik t WHERE $w)";
        $par += $pr;
    }

    $total = (int)db_value('SELECT ' . implode(' + ', $counts), $par);

    $rows = db_all(
        'SELECT m.*, w.nama_lengkap AS nama_warga, pt.nama_lengkap AS nama_petugas, b.nama_unit
         FROM (' . implode(' UNION ALL ', $parts) . ') m
         JOIN users w ON w.id_user = m.id_warga
         JOIN users pt ON pt.id_user = m.id_petugas
         JOIN bank_sampah_unit b ON b.id_unit = m.id_unit
         ORDER BY m.tanggal DESC, (m.tipe = \'tarik\') DESC, m.id_transaksi DESC
         LIMIT :lim OFFSET :off',
        $par + [':lim' => $limit, ':off' => $offset]
    );

    $data = array_map(function ($r) {
        $isSetor = $r['tipe'] === 'setor';
        $nominal = (float)$r['nominal'];
        return [
            'tipe'          => $r['tipe'],
            'arah'          => $isSetor ? 'kredit' : 'debit',
            'id_transaksi'  => (int)$r['id_transaksi'],
            'tanggal'       => $r['tanggal'],
            'keterangan'    => $r['keterangan'],
            'berat_kg'      => $r['berat_kg'] === null ? null : (float)$r['berat_kg'],
            'kredit'        => $isSetor ? $nominal : 0.0,
            'debit'         => $isSetor ? 0.0 : $nominal,
            'saldo_setelah' => (float)$r['saldo_setelah'],
            'id_warga'      => (int)$r['id_warga'],
            'nama_warga'    => $r['nama_warga'],
            'id_petugas'    => (int)$r['id_petugas'],
            'nama_petugas'  => $r['nama_petugas'],
            'id_unit'       => (int)$r['id_unit'],
            'nama_unit'     => $r['nama_unit'],
        ];
    }, $rows);

    ok($data, 'OK', 200, paging_meta($page, $limit, $total));
}
