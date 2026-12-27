<?php
/**
 * Tes otomatis logika inti (login, setor, tarik, saldo, hak akses, rekap).
 *
 * Cara pakai (setelah schema.sql + seed_contoh.sql di-import & XAMPP Apache + MySQL nyala):
 *   php tests/smoke_test.php http://localhost/bank-sampah-api/public
 *
 * PENTING: jalankan hanya di database PERCOBAAN (schema.sql + seed_contoh.sql),
 * bukan di database berisi data asli. Tes ini membuat nasabah, kategori, unit,
 * dan transaksi baru tiap dijalankan, tapi tidak mengubah akun/harga dari seed_contoh.sql.
 * Aman dijalankan berulang.
 */

$base = rtrim($argv[1] ?? 'http://localhost/bank-sampah-api/public', '/');
$pass = 0;
$fail = 0;

function call(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    global $base;
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) {
        $headers[] = "Authorization: Bearer $token";
    }
    $ctx = stream_context_create(['http' => [
        'method'        => $method,
        'header'        => implode("\r\n", $headers),
        'content'       => $body !== null ? json_encode($body) : '',
        'ignore_errors' => true,
        'timeout'       => 20,
    ]]);
    $raw = @file_get_contents($base . $path, false, $ctx);
    $status = 0;
    $hdrs = $http_response_header ?? [];
    if (isset($hdrs[0]) && preg_match('#HTTP/\S+\s+(\d+)#', $hdrs[0], $m)) {
        $status = (int)$m[1];
    }
    return ['status' => $status, 'json' => json_decode((string)$raw, true), 'raw' => (string)$raw, 'headers' => $hdrs];
}

function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [OK]    $name\n";
    } else {
        $fail++;
        echo "  [GAGAL] $name" . ($detail !== '' ? "  -> $detail" : '') . "\n";
    }
}

function same($a, $b): bool
{
    return abs((float)$a - (float)$b) < 0.005;
}

function login(string $hp, string $pin): ?string
{
    $r = call('POST', '/auth/login', ['no_hp' => $hp, 'pin' => $pin]);
    return $r['json']['data']['token'] ?? null;
}

function d(array $r)
{
    return $r['json']['data'] ?? null;
}

function section(string $t): void
{
    echo "\n== $t\n";
}

// ------------------------------------------------------------------
section('Koneksi & login');
$r = call('GET', '/');
check('API hidup & database terhubung', $r['status'] === 200 && ($r['json']['data']['database'] ?? '') === 'terhubung', $r['raw']);

$admin = login('081200000001', '123456');
$bsu1 = login('081200000002', '123456');
$bsu2 = login('081200000003', '123456');
check('login Admin, BSU RW01, BSU RW02 (PIN 123456)', $admin && $bsu1 && $bsu2);
if (!$admin || !$bsu1 || !$bsu2) {
    echo "\nTes berhenti: akun contoh tidak ditemukan.\n";
    echo "Tes ini butuh database PERCOBAAN yang sudah di-import schema.sql + seed_contoh.sql.\n";
    echo "(Jangan jalankan di database yang berisi data asli.)\n";
    exit(2);
}
check('PIN salah ditolak (401)', call('POST', '/auth/login', ['no_hp' => '081200000002', 'pin' => '000000'])['status'] === 401);
check('No. HP tidak terdaftar ditolak (401)', call('POST', '/auth/login', ['no_hp' => '081299999999', 'pin' => '123456'])['status'] === 401);
check('tanpa token ditolak (401)', call('GET', '/nasabah')['status'] === 401);
check('token dipalsukan ditolak (401)', call('GET', '/nasabah', null, $bsu1 . 'x')['status'] === 401);

// ------------------------------------------------------------------
section('Master kategori (Admin)');
$rand = substr(md5((string)microtime(true)), 0, 6);
$kA = d(call('POST', '/kategori', ['nama_sampah' => "Tes A $rand", 'jenis_kategori' => 'Tes', 'harga_per_kg' => 1600], $admin));
$kB = d(call('POST', '/kategori', ['nama_sampah' => "Tes B $rand", 'jenis_kategori' => 'Tes', 'harga_per_kg' => '1500'], $admin));
$kC = d(call('POST', '/kategori', ['nama_sampah' => "Tes C $rand", 'jenis_kategori' => 'Tes', 'harga_per_kg' => '1333.33'], $admin));
check('Admin bisa tambah 3 kategori', $kA && $kB && $kC);
check('BSU tidak boleh tambah kategori (403)', call('POST', '/kategori', ['nama_sampah' => "X $rand", 'jenis_kategori' => 'Tes', 'harga_per_kg' => 1], $bsu1)['status'] === 403);
check('nama kategori kembar ditolak (409)', call('POST', '/kategori', ['nama_sampah' => "Tes A $rand", 'jenis_kategori' => 'Tes', 'harga_per_kg' => 1], $admin)['status'] === 409);
$kat = d(call('GET', '/kategori', null, $bsu1));
check('katalog harga bisa dilihat BSU', is_array($kat) && count($kat) >= 3);

// ------------------------------------------------------------------
section('Daftar nasabah');
$hp = '0812' . str_pad((string)mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
$r = call('POST', '/nasabah', ['nama_lengkap' => "Warga Tes $rand", 'no_hp' => $hp, 'pin' => '654321', 'rt' => '03'], $bsu1);
$w = d($r);
check('BSU RW01 mendaftarkan warga (201), otomatis unit RW01', $r['status'] === 201 && $w['id_unit'] === 2 && same($w['saldo_aktif'], 0), $r['raw']);
$wid = $w['id_user'];
check('No. HP kembar ditolak (409)', call('POST', '/nasabah', ['nama_lengkap' => 'X', 'no_hp' => $hp, 'pin' => '654321'], $bsu1)['status'] === 409);
check('BSU tidak boleh daftar warga di unit lain (403)', call('POST', '/nasabah', ['nama_lengkap' => 'X', 'no_hp' => '0812' . mt_rand(10000000, 99999999), 'pin' => '654321', 'id_unit' => 3], $bsu1)['status'] === 403);
check('PIN terlalu pendek ditolak (422)', call('POST', '/nasabah', ['nama_lengkap' => 'X', 'no_hp' => '0812' . mt_rand(10000000, 99999999), 'pin' => '12'], $bsu1)['status'] === 422);
$list = d(call('GET', '/nasabah?q=' . urlencode("Warga Tes $rand"), null, $bsu1));
check('pencarian nasabah ketemu', is_array($list) && count($list) === 1);
check('BSU RW02 tidak bisa lihat warga RW01 (403)', call('GET', "/nasabah/$wid", null, $bsu2)['status'] === 403);

// ------------------------------------------------------------------
section('Setor sampah (KREDIT)');
$saldo = 0.0;
$saldoSetelah = [];   // dicatat untuk dicocokkan dengan riwayat

$r = call('POST', '/setor', ['id_warga' => $wid, 'items' => [
    ['id_kategori' => $kA['id_kategori'], 'berat_kg' => 1.90],
    ['id_kategori' => $kB['id_kategori'], 'berat_kg' => '0,95'],      // koma desimal ala Indonesia
]], $bsu1);
$s1 = d($r);
check('setor 2 item (201)', $r['status'] === 201, $r['raw']);
check('subtotal 1.90 kg x 1600 = 3040', same($s1['items'][0]['subtotal_rupiah'] ?? -1, 3040));
check('subtotal 0.95 kg x 1500 = 1425', same($s1['items'][1]['subtotal_rupiah'] ?? -1, 1425));
check('total berat 2.85 & total rupiah 4465', same($s1['total_berat_kg'] ?? -1, 2.85) && same($s1['total_rupiah'] ?? -1, 4465));
$saldo = 4465;
$saldoSetelah[] = $saldo;
check('saldo_setelah = 4465', same($s1['saldo_setelah'] ?? -1, $saldo));
check('lokasi setor tercatat di unit petugas (RW01)', ($s1['id_unit'] ?? 0) === 2);

// Pembulatan: 0.03 kg x Rp1333,33 = 39,9999 -> 40,00
$r = call('POST', '/setor', ['id_warga' => $wid, 'items' => [['id_kategori' => $kC['id_kategori'], 'berat_kg' => 0.03]]], $bsu1);
check('pembulatan 0.03 x 1333.33 = 40.00', same(d($r)['total_rupiah'] ?? -1, 40.00), $r['raw']);
$saldo += 40;
$saldoSetelah[] = $saldo;

// Snapshot harga
call('PUT', '/kategori/' . $kA['id_kategori'], ['harga_per_kg' => 1700], $admin);
$r = call('POST', '/setor', ['id_warga' => $wid, 'items' => [['id_kategori' => $kA['id_kategori'], 'berat_kg' => 1]], 'catatan' => 'setoran kedua'], $bsu1);
$s2 = d($r);
check('harga baru dipakai untuk setoran baru (1700)', same($s2['items'][0]['harga_satuan'] ?? -1, 1700) && same($s2['total_rupiah'] ?? -1, 1700));
$saldo += 1700;
$saldoSetelah[] = $saldo;
$old = d(call('GET', '/setor/' . $s1['id_setor'], null, $bsu1));
check('setoran lama TETAP pakai harga lama (1600) = snapshot', same($old['items'][0]['harga_satuan'] ?? -1, 1600));

// Input salah
$bad = function (string $nama, array $items) use ($wid, $bsu1) {
    $r = call('POST', '/setor', ['id_warga' => $wid, 'items' => $items], $bsu1);
    check($nama . ' ditolak (422)', $r['status'] === 422, 'status=' . $r['status']);
};
$bad('berat 0', [['id_kategori' => $kA['id_kategori'], 'berat_kg' => 0]]);
$bad('berat negatif', [['id_kategori' => $kA['id_kategori'], 'berat_kg' => -1]]);
$bad('berat bukan angka', [['id_kategori' => $kA['id_kategori'], 'berat_kg' => 'abc']]);
$bad('berat 3 angka desimal (1.005)', [['id_kategori' => $kA['id_kategori'], 'berat_kg' => '1.005']]);
$bad('berat kelewat besar (99999 kg)', [['id_kategori' => $kA['id_kategori'], 'berat_kg' => 99999]]);
$bad('kategori tidak ada', [['id_kategori' => 999999, 'berat_kg' => 1]]);
$bad('items kosong', []);
check('setoran gagal tidak mengubah saldo', same(d(call('GET', "/nasabah/$wid", null, $bsu1))['saldo_aktif'], $saldo));

// ------------------------------------------------------------------
section('Tarik saldo (DEBIT)');
$r = call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => 1000, 'keterangan' => 'ambil tunai'], $bsu1);
$t1 = d($r);
$saldo -= 1000;
$saldoSetelah[] = $saldo;
check('tarik 1000 (201), saldo berkurang', $r['status'] === 201 && same($t1['saldo_setelah'] ?? -1, $saldo), $r['raw']);

$before = d(call('GET', "/nasabah/$wid", null, $bsu1))['saldo_aktif'];
$r = call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => $saldo + 1], $bsu1);
check('tarik melebihi saldo ditolak (422)', $r['status'] === 422 && strpos($r['json']['message'] ?? '', 'Saldo tidak cukup') === 0, $r['raw']);
check('saldo tidak berubah setelah tarikan ditolak', same(d(call('GET', "/nasabah/$wid", null, $bsu1))['saldo_aktif'], $before));
check('nominal 0 ditolak (422)', call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => 0], $bsu1)['status'] === 422);
check('nominal negatif ditolak (422)', call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => -5], $bsu1)['status'] === 422);
check('nominal bukan angka ditolak (422)', call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => 'abc'], $bsu1)['status'] === 422);

$r = call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => $saldo], $bsu1);
check('tarik PAS sebesar saldo boleh, saldo jadi 0', $r['status'] === 201 && same(d($r)['saldo_setelah'] ?? -1, 0), $r['raw']);
$saldo = 0;
$saldoSetelah[] = 0;
check('tarik saat saldo 0 ditolak (422)', call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => 1], $bsu1)['status'] === 422);

// Admin menyetor langsung di Bank Utama
$r = call('POST', '/setor', ['id_warga' => $wid, 'items' => [['id_kategori' => $kB['id_kategori'], 'berat_kg' => 2]]], $admin);
$s3 = d($r);
check('Admin boleh setor untuk warga unit mana pun, lokasi = Bank Utama', $r['status'] === 201 && ($s3['id_unit'] ?? 0) === 1 && same($s3['total_rupiah'] ?? -1, 3000), $r['raw']);
$saldo = 3000;
$saldoSetelah[] = 3000;

// ------------------------------------------------------------------
section('Pembatasan akses antar unit');
check('BSU RW02 tidak bisa setor untuk warga RW01 (403)', call('POST', '/setor', ['id_warga' => $wid, 'items' => [['id_kategori' => $kA['id_kategori'], 'berat_kg' => 1]]], $bsu2)['status'] === 403);
check('BSU RW02 tidak bisa tarik saldo warga RW01 (403)', call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => 100], $bsu2)['status'] === 403);
check('BSU RW02 tidak bisa lihat riwayat warga RW01 (403)', call('GET', "/riwayat?id_warga=$wid", null, $bsu2)['status'] === 403);
check('BSU RW02 tidak bisa buka detail setoran unit RW01 (403)', call('GET', '/setor/' . $s1['id_setor'], null, $bsu2)['status'] === 403);
check('setor ke id_warga yang bukan warga -> 404', call('POST', '/setor', ['id_warga' => 1, 'items' => [['id_kategori' => $kA['id_kategori'], 'berat_kg' => 1]]], $admin)['status'] === 404);
check('BSU tidak boleh buka endpoint Admin (/dashboard, /unit)', call('GET', '/dashboard', null, $bsu1)['status'] === 403 && call('GET', '/unit', null, $bsu1)['status'] === 403);

// ------------------------------------------------------------------
section('Sisi warga: saldo & riwayat');
$wTok = login($hp, '654321');
check('warga login pakai No. HP + PIN', (bool)$wTok);
$me = d(call('GET', '/auth/me', null, $wTok));
check('saldo di /auth/me = saldo hasil hitungan (' . $saldo . ')', same($me['saldo_aktif'] ?? -1, $saldo), json_encode($me));
check('warga tidak boleh setor/tarik/kelola nasabah (403)',
    call('POST', '/setor', ['id_warga' => $wid, 'items' => []], $wTok)['status'] === 403
    && call('POST', '/tarik', ['id_warga' => $wid, 'nominal' => 1], $wTok)['status'] === 403
    && call('GET', '/nasabah', null, $wTok)['status'] === 403);

$r = call('GET', '/riwayat?limit=100', null, $wTok);
$rows = d($r);
$meta = $r['json']['meta'] ?? [];
$nTx = count($saldoSetelah);
check("riwayat berisi $nTx mutasi (4 setor + 2 tarik)", count($rows) === $nTx && ($meta['total'] ?? -1) === $nTx, 'dapat ' . count($rows));
$kredit = array_sum(array_column($rows, 'kredit'));
$debit = array_sum(array_column($rows, 'debit'));
check('total kredit - total debit = saldo_aktif', same($kredit - $debit, $saldo), "kredit=$kredit debit=$debit");
$got = array_map(function ($x) { return round($x['saldo_setelah'], 2); }, $rows);
$exp = array_map(function ($x) { return round($x, 2); }, $saldoSetelah);
sort($got);
sort($exp);
check('semua nilai saldo_setelah di riwayat cocok dengan hitungan', $got === $exp, json_encode($got) . ' vs ' . json_encode($exp));
check('tidak ada saldo_setelah yang minus', min($got) >= 0);
check('filter tipe=tarik hanya 2 baris', count(d(call('GET', '/riwayat?tipe=tarik', null, $wTok))) === 2);
$today = date('Y-m-d');
check('filter tanggal hari ini mengembalikan semua', ($r2 = call('GET', "/riwayat?dari=$today&sampai=$today&limit=100", null, $wTok)) && count(d($r2)) === $nTx);
check('filter tanggal besok mengembalikan 0', count(d(call('GET', '/riwayat?dari=' . date('Y-m-d', strtotime('+1 day')), null, $wTok))) === 0);
$r = call('GET', '/riwayat?limit=2&page=2', null, $wTok);
check('paging limit=2 page=2 -> 2 baris', count(d($r)) === 2 && ($r['json']['meta']['total_pages'] ?? 0) === (int)ceil($nTx / 2));
check('format tanggal salah ditolak (422)', call('GET', '/riwayat?dari=kemarin', null, $wTok)['status'] === 422);

// warga lain tidak boleh dilihat
$other = d(call('GET', '/nasabah?q=081200000011', null, $bsu1));
$otherId = $other[0]['id_user'] ?? 0;
$so = d(call('POST', '/setor', ['id_warga' => $otherId, 'items' => [['id_kategori' => $kB['id_kategori'], 'berat_kg' => 1]]], $bsu1));
check('warga tidak boleh buka setoran milik warga lain (403)', $so && call('GET', '/setor/' . $so['id_setor'], null, $wTok)['status'] === 403);
$rr = d(call('GET', "/riwayat?id_warga=$otherId", null, $wTok));
check('warga mengirim id_warga orang lain di riwayat -> tetap hanya miliknya', count($rr) === $nTx);

$wtmp = d(call('GET', '/setor/' . $s1['id_setor'], null, $wTok));
check('warga bisa buka detail setoran sendiri', ($wtmp['id_setor'] ?? 0) === $s1['id_setor']);

// ------------------------------------------------------------------
section('Ganti PIN');
check('ganti PIN dengan PIN lama salah ditolak (422)', call('POST', '/auth/ganti-pin', ['pin_lama' => '000000', 'pin_baru' => '111222'], $wTok)['status'] === 422);
check('ganti PIN berhasil', call('POST', '/auth/ganti-pin', ['pin_lama' => '654321', 'pin_baru' => '111222'], $wTok)['status'] === 200);
check('login PIN lama gagal, PIN baru berhasil', login($hp, '654321') === null && login($hp, '111222') !== null);
check('BSU reset PIN nasabah unitnya', call('POST', "/nasabah/$wid/reset-pin", ['pin_baru' => '654321'], $bsu1)['status'] === 200 && login($hp, '654321') !== null);

// ------------------------------------------------------------------
section('Rekap & dashboard');
$r = call('GET', "/rekap?dari=$today&sampai=$today&id_unit=2", null, $admin);
$rek = d($r);
$rowA = null;
foreach (($rek['per_kategori'] ?? []) as $x) {
    if ($x['id_kategori'] === $kA['id_kategori']) {
        $rowA = $x;
    }
}
check('rekap unit RW01: kategori A = 1.90 + 1.00 kg, Rp 3040 + 1700', $rowA && same($rowA['total_berat_kg'], 2.90) && same($rowA['total_rupiah'], 4740), $r['raw']);
check('rekap mencatat total tarik', ($rek['total']['jumlah_transaksi_tarik'] ?? 0) >= 2);
$r = call('GET', "/rekap?dari=$today&sampai=$today", null, $bsu1);
check('rekap BSU otomatis hanya unitnya sendiri', ($r['json']['data']['unit']['id_unit'] ?? 0) === 2);
$r = call('GET', "/rekap?dari=$today&sampai=$today&format=csv", null, $admin);
$ct = implode(' ', $r['headers']);
check('rekap format CSV bisa diunduh', stripos($ct, 'text/csv') !== false && strpos($r['raw'], "Tes A $rand") !== false);
check('rekap dengan dari > sampai ditolak (422)', call('GET', '/rekap?dari=2026-12-31&sampai=2026-01-01', null, $admin)['status'] === 422);
$dash = d(call('GET', '/dashboard', null, $admin));
check('dashboard Admin tampil', isset($dash['total']['jumlah_warga']) && count($dash['per_unit'] ?? []) >= 3);

// ------------------------------------------------------------------
section('Kelola unit & petugas (Admin) + nonaktif');
$rw = 'T' . mt_rand(100, 999);
$r = call('POST', '/unit', ['nama_unit' => "BSU RW $rw", 'rw' => $rw, 'nama_ketua' => 'Ketua Tes'], $admin);
$unit = d($r);
check('Admin tambah unit RW baru (201)', $r['status'] === 201 && ($unit['tipe_unit'] ?? '') === 'unit_rw', $r['raw']);
check('RW kembar ditolak (409)', call('POST', '/unit', ['nama_unit' => 'x', 'rw' => $rw, 'nama_ketua' => 'x'], $admin)['status'] === 409);
$hpP = '0812' . str_pad((string)mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
$r = call('POST', '/petugas', ['nama_lengkap' => 'Petugas Tes', 'no_hp' => $hpP, 'pin' => '123456', 'id_unit' => $unit['id_unit']], $admin);
check('Admin buat akun petugas -> role otomatis bsu', $r['status'] === 201 && (d($r)['role'] ?? '') === 'bsu', $r['raw']);
$pTok = login($hpP, '123456');
check('petugas baru bisa login & akses /nasabah', $pTok && call('GET', '/nasabah', null, $pTok)['status'] === 200);
call('PUT', '/unit/' . $unit['id_unit'], ['status_aktif' => false], $admin);
check('unit dinonaktifkan -> petugasnya ditolak (403)', call('GET', '/nasabah', null, $pTok)['status'] === 403 && call('POST', '/auth/login', ['no_hp' => $hpP, 'pin' => '123456'])['status'] === 403);
check('Bank Utama tidak boleh dinonaktifkan (422)', call('PUT', '/unit/1', ['status_aktif' => false], $admin)['status'] === 422);

// ------------------------------------------------------------------
section('Edit petugas (PUT /petugas/{id})');
$meAdmin = d(call('GET', '/auth/me', null, $admin));
$rw2 = 'U' . mt_rand(100, 999);
$u2 = d(call('POST', '/unit', ['nama_unit' => "BSU RW $rw2", 'rw' => $rw2, 'nama_ketua' => 'Ketua Tes 2'], $admin));
$hpQ = '0813' . str_pad((string)mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
$hpQ2 = '0814' . str_pad((string)mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
$q = d(call('POST', '/petugas', ['nama_lengkap' => 'Petugas Edit', 'no_hp' => $hpQ, 'pin' => '123456', 'id_unit' => $u2['id_unit']], $admin));
$qid = $q['id_user'] ?? 0;
$qTok = login($hpQ, '123456');

$r = call('PUT', "/petugas/$qid", ['nama_lengkap' => 'Petugas Sudah Diedit'], $admin);
check('Admin ubah nama petugas (200)', $r['status'] === 200 && (d($r)['nama_lengkap'] ?? '') === 'Petugas Sudah Diedit', $r['raw']);
check('response tidak membocorkan pin_hash', strpos($r['raw'], 'pin') === false);

$r = call('PUT', "/petugas/$qid", ['no_hp' => '+62' . substr($hpQ2, 1)], $admin);
check('no. HP baru dinormalisasi (+62 -> 08)', $r['status'] === 200 && (d($r)['no_hp'] ?? '') === $hpQ2, $r['raw']);
check('login dengan no. HP lama gagal, dengan yang baru berhasil', login($hpQ, '123456') === null && login($hpQ2, '123456') !== null);
check('no. HP milik akun lain ditolak (409)', call('PUT', "/petugas/$qid", ['no_hp' => $meAdmin['no_hp']], $admin)['status'] === 409);

$r = call('PUT', "/petugas/$qid", ['id_unit' => 1], $admin);
check('pindah ke Bank Utama -> role otomatis utama', $r['status'] === 200 && (d($r)['role'] ?? '') === 'utama', $r['raw']);
check('token lama langsung dapat hak Admin (role dibaca ulang dari DB)', call('GET', '/unit', null, $qTok)['status'] === 200);
$r = call('PUT', "/petugas/$qid", ['id_unit' => $u2['id_unit']], $admin);
check('pindah balik ke unit RW -> role otomatis bsu', $r['status'] === 200 && (d($r)['role'] ?? '') === 'bsu', $r['raw']);
check('hak Admin langsung dicabut lagi (403)', call('GET', '/unit', null, $qTok)['status'] === 403);

check('pindah ke unit yang tidak ada ditolak (422)', call('PUT', "/petugas/$qid", ['id_unit' => 999999], $admin)['status'] === 422);
check('pindah ke unit nonaktif ditolak (422)', call('PUT', "/petugas/$qid", ['id_unit' => $unit['id_unit']], $admin)['status'] === 422);
check('Admin tidak boleh memindahkan akunnya sendiri (422)', call('PUT', '/petugas/' . $meAdmin['id_user'], ['id_unit' => $u2['id_unit']], $admin)['status'] === 422);
check('Admin tetap boleh edit nama akunnya sendiri (200)', call('PUT', '/petugas/' . $meAdmin['id_user'], ['nama_lengkap' => $meAdmin['nama_lengkap']], $admin)['status'] === 200);
check('body tanpa field yang valid ditolak (422)', call('PUT', "/petugas/$qid", ['abc' => 1], $admin)['status'] === 422);
check('PUT /petugas/{id_warga} -> 404 (bukan petugas)', call('PUT', '/petugas/' . $wid, ['nama_lengkap' => 'x'], $admin)['status'] === 404);
check('petugas tidak ada -> 404', call('PUT', '/petugas/999999', ['nama_lengkap' => 'x'], $admin)['status'] === 404);
check('pengurus BSU tidak boleh edit petugas (403)', call('PUT', "/petugas/$qid", ['nama_lengkap' => 'x'], $bsu1)['status'] === 403);
check('warga tidak boleh edit petugas (403)', call('PUT', "/petugas/$qid", ['nama_lengkap' => 'x'], $wTok)['status'] === 403);
// bersih-bersih: nonaktifkan unit tes
call('PUT', '/unit/' . $u2['id_unit'], ['status_aktif' => false], $admin);

// ------------------------------------------------------------------
section('Kategori nonaktif');
call('PUT', '/kategori/' . $kC['id_kategori'], ['is_active' => false], $admin);
check('kategori nonaktif tidak bisa dipakai setor (422)', call('POST', '/setor', ['id_warga' => $wid, 'items' => [['id_kategori' => $kC['id_kategori'], 'berat_kg' => 1]]], $bsu1)['status'] === 422);
// bersih-bersih: nonaktifkan kategori tes supaya tidak mengotori katalog
call('PUT', '/kategori/' . $kA['id_kategori'], ['is_active' => false], $admin);
call('PUT', '/kategori/' . $kB['id_kategori'], ['is_active' => false], $admin);

echo "\n================================\n";
echo "Berhasil: $pass   Gagal: $fail\n";
exit($fail > 0 ? 1 : 0);
