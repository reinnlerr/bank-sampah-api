<?php
declare(strict_types=1);

/** Rekap & dashboard. */

/**
 * GET /rekap?dari=YYYY-MM-DD&sampai=YYYY-MM-DD&id_unit=&format=json|csv
 *  - Default periode: tanggal 1 bulan ini sampai hari ini.
 *  - Pengurus BSU: otomatis unitnya sendiri. Admin: semua unit, atau pilih ?id_unit=
 *  - Dihitung berdasarkan LOKASI transaksi (id_unit di transaksi_setor/tarik).
 *  - format=csv -> file CSV (pemisah titik-koma, enak dibuka di Excel Indonesia).
 *    Format resmi laporan DLH belum fix, ini versi rekap per jenis sampah.
 */
function rekap_unit(array $user, array $p): void
{
    $dari = v_date($_GET, 'dari') ?? date('Y-m-01');
    $sampai = v_date($_GET, 'sampai') ?? date('Y-m-d');
    if ($dari > $sampai) {
        v_fail('dari', 'dari tidak boleh lebih besar dari sampai');
    }
    $format = $_GET['format'] ?? 'json';
    if ($format !== 'json' && $format !== 'csv') {
        v_fail('format', 'format harus json atau csv');
    }

    $idUnit = null;
    if ($user['role'] === 'bsu') {
        $idUnit = (int)$user['id_unit'];
    } elseif (!empty($_GET['id_unit'])) {
        $idUnit = (int)$_GET['id_unit'];
    }
    $unit = null;
    if ($idUnit !== null) {
        $unit = db_one('SELECT id_unit, nama_unit FROM bank_sampah_unit WHERE id_unit = :id', [':id' => $idUnit]);
        if (!$unit) {
            throw new ApiException(404, 'Unit tidak ditemukan');
        }
    }

    $par = [':d' => $dari . ' 00:00:00', ':e' => date('Y-m-d', strtotime($sampai . ' +1 day')) . ' 00:00:00'];
    $unitSql = '';
    if ($idUnit !== null) {
        $unitSql = ' AND s.id_unit = :u';
        $par[':u'] = $idUnit;
    }

    $perKategori = db_all(
        "SELECT k.id_kategori, k.nama_sampah, k.jenis_kategori,
                SUM(d.berat_kg) AS total_berat_kg, SUM(d.subtotal_rupiah) AS total_rupiah,
                COUNT(DISTINCT s.id_setor) AS jumlah_transaksi
         FROM detail_setor d
         JOIN transaksi_setor s ON s.id_setor = d.id_setor
         JOIN kategori_sampah k ON k.id_kategori = d.id_kategori
         WHERE s.tanggal_setor >= :d AND s.tanggal_setor < :e $unitSql
         GROUP BY k.id_kategori, k.nama_sampah, k.jenis_kategori
         ORDER BY k.jenis_kategori, k.nama_sampah",
        $par
    );

    $setor = db_one(
        "SELECT COUNT(*) AS jumlah, COALESCE(SUM(total_berat_kg),0) AS berat, COALESCE(SUM(total_rupiah),0) AS rupiah
         FROM transaksi_setor s WHERE s.tanggal_setor >= :d AND s.tanggal_setor < :e $unitSql",
        $par
    );
    $tarikSql = str_replace('s.id_unit', 't.id_unit', $unitSql);
    $tarik = db_one(
        "SELECT COUNT(*) AS jumlah, COALESCE(SUM(nominal_tarik),0) AS rupiah
         FROM transaksi_tarik t WHERE t.tanggal_tarik >= :d AND t.tanggal_tarik < :e $tarikSql",
        $par
    );

    $rows = array_map(function ($r) {
        return [
            'id_kategori'      => (int)$r['id_kategori'],
            'nama_sampah'      => $r['nama_sampah'],
            'jenis_kategori'   => $r['jenis_kategori'],
            'total_berat_kg'   => (float)$r['total_berat_kg'],
            'total_rupiah'     => (float)$r['total_rupiah'],
            'jumlah_transaksi' => (int)$r['jumlah_transaksi'],
        ];
    }, $perKategori);

    $total = [
        'jumlah_transaksi_setor' => (int)$setor['jumlah'],
        'total_berat_kg'         => (float)$setor['berat'],
        'total_setor_rupiah'     => (float)$setor['rupiah'],
        'jumlah_transaksi_tarik' => (int)$tarik['jumlah'],
        'total_tarik_rupiah'     => (float)$tarik['rupiah'],
    ];

    if ($format === 'csv') {
        $name = 'rekap_' . str_replace('-', '', $dari) . '_' . str_replace('-', '', $sampai) . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");   // BOM supaya Excel membaca UTF-8
        fputcsv($out, ['Rekap Bank Sampah Kelurahan Binong'], ';');
        fputcsv($out, ['Unit', $unit ? $unit['nama_unit'] : 'Semua unit'], ';');
        fputcsv($out, ['Periode', "$dari s/d $sampai"], ';');
        fputcsv($out, [], ';');
        fputcsv($out, ['Jenis', 'Nama Sampah', 'Total Berat (kg)', 'Total Rupiah', 'Jumlah Transaksi'], ';');
        foreach ($rows as $r) {
            fputcsv($out, [$r['jenis_kategori'], $r['nama_sampah'], $r['total_berat_kg'], $r['total_rupiah'], $r['jumlah_transaksi']], ';');
        }
        fputcsv($out, ['TOTAL SETOR', '', $total['total_berat_kg'], $total['total_setor_rupiah'], $total['jumlah_transaksi_setor']], ';');
        fputcsv($out, ['TOTAL TARIK', '', '', $total['total_tarik_rupiah'], $total['jumlah_transaksi_tarik']], ';');
        fclose($out);
        exit;
    }

    ok([
        'periode'      => ['dari' => $dari, 'sampai' => $sampai],
        'unit'         => $unit ? ['id_unit' => (int)$unit['id_unit'], 'nama_unit' => $unit['nama_unit']] : null,
        'per_kategori' => $rows,
        'total'        => $total,
    ]);
}

/** GET /dashboard : ringkasan transparansi kelurahan (Admin Utama) */
function dashboard(array $user, array $p): void
{
    $awalBulan = date('Y-m-01') . ' 00:00:00';

    $t = db_one(
        "SELECT
           (SELECT COUNT(*) FROM users WHERE role = 'warga') AS jumlah_warga,
           (SELECT COUNT(*) FROM bank_sampah_unit WHERE tipe_unit = 'unit_rw' AND status_aktif = 1) AS jumlah_bsu_aktif,
           (SELECT COALESCE(SUM(saldo_aktif),0) FROM users WHERE role = 'warga') AS total_saldo_warga,
           (SELECT COALESCE(SUM(total_berat_kg),0) FROM transaksi_setor) AS total_berat_kg,
           (SELECT COALESCE(SUM(total_rupiah),0) FROM transaksi_setor) AS total_setor_rupiah,
           (SELECT COALESCE(SUM(nominal_tarik),0) FROM transaksi_tarik) AS total_tarik_rupiah"
    );
    $b = db_one(
        'SELECT COUNT(*) AS jumlah, COALESCE(SUM(total_berat_kg),0) AS berat, COALESCE(SUM(total_rupiah),0) AS rupiah
         FROM transaksi_setor WHERE tanggal_setor >= :d',
        [':d' => $awalBulan]
    );
    $units = db_all(
        "SELECT b.id_unit, b.nama_unit, b.tipe_unit,
                (SELECT COUNT(*) FROM users u WHERE u.id_unit = b.id_unit AND u.role = 'warga') AS jumlah_warga,
                COALESCE(SUM(s.total_berat_kg), 0) AS total_berat_kg,
                COALESCE(SUM(s.total_rupiah), 0) AS total_setor_rupiah,
                COALESCE(SUM(CASE WHEN s.tanggal_setor >= :d THEN s.total_berat_kg END), 0) AS berat_bulan_ini
         FROM bank_sampah_unit b
         LEFT JOIN transaksi_setor s ON s.id_unit = b.id_unit
         GROUP BY b.id_unit, b.nama_unit, b.tipe_unit
         ORDER BY b.id_unit",
        [':d' => $awalBulan]
    );

    ok([
        'total' => [
            'jumlah_warga'       => (int)$t['jumlah_warga'],
            'jumlah_bsu_aktif'   => (int)$t['jumlah_bsu_aktif'],
            'total_saldo_warga'  => (float)$t['total_saldo_warga'],
            'total_berat_kg'     => (float)$t['total_berat_kg'],
            'total_setor_rupiah' => (float)$t['total_setor_rupiah'],
            'total_tarik_rupiah' => (float)$t['total_tarik_rupiah'],
        ],
        'bulan_ini' => [
            'jumlah_transaksi_setor' => (int)$b['jumlah'],
            'total_berat_kg'         => (float)$b['berat'],
            'total_setor_rupiah'     => (float)$b['rupiah'],
        ],
        'per_unit' => array_map(function ($u) {
            return [
                'id_unit'            => (int)$u['id_unit'],
                'nama_unit'          => $u['nama_unit'],
                'tipe_unit'          => $u['tipe_unit'],
                'jumlah_warga'       => (int)$u['jumlah_warga'],
                'total_berat_kg'     => (float)$u['total_berat_kg'],
                'total_setor_rupiah' => (float)$u['total_setor_rupiah'],
                'berat_bulan_ini'    => (float)$u['berat_bulan_ini'],
            ];
        }, $units),
    ]);
}
