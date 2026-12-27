<?php
declare(strict_types=1);

/**
 * Daftar endpoint.  [METHOD, path, fungsi handler, role yang boleh (null = publik)]
 * Role: 'warga' = nasabah, 'bsu' = pengurus BSU RW, 'utama' = Admin Utama, '*' = semua yang sudah login
 */
return [
    ['GET',  '/',                       'api_info',            null],

    // Auth
    ['POST', '/auth/login',             'auth_login',          null],
    ['GET',  '/auth/me',                'auth_me',             ['*']],
    ['POST', '/auth/ganti-pin',         'auth_ganti_pin',      ['*']],

    // Katalog harga sampah
    ['GET',  '/kategori',               'kategori_list',       ['*']],
    ['POST', '/kategori',               'kategori_create',     ['utama']],
    ['PUT',  '/kategori/{id}',          'kategori_update',     ['utama']],

    // Unit (BSU RW) & petugas
    ['GET',  '/unit',                   'unit_list',           ['utama']],
    ['POST', '/unit',                   'unit_create',         ['utama']],
    ['PUT',  '/unit/{id}',              'unit_update',         ['utama']],
    ['GET',  '/petugas',                'petugas_list',        ['utama']],
    ['POST', '/petugas',                'petugas_create',      ['utama']],
    ['PUT',  '/petugas/{id}',           'petugas_update',      ['utama']],
    ['POST', '/petugas/{id}/reset-pin', 'petugas_reset_pin',   ['utama']],

    // Nasabah
    ['GET',  '/nasabah',                'nasabah_list',        ['bsu', 'utama']],
    ['POST', '/nasabah',                'nasabah_create',      ['bsu', 'utama']],
    ['GET',  '/nasabah/{id}',           'nasabah_detail',      ['bsu', 'utama']],
    ['PUT',  '/nasabah/{id}',           'nasabah_update',      ['bsu', 'utama']],
    ['POST', '/nasabah/{id}/reset-pin', 'nasabah_reset_pin',   ['bsu', 'utama']],

    // Transaksi
    ['POST', '/setor',                  'setor_create',        ['bsu', 'utama']],
    ['POST', '/tarik',                  'tarik_create',        ['bsu', 'utama']],
    ['GET',  '/setor/{id}',             'setor_detail',        ['*']],
    ['GET',  '/riwayat',                'riwayat_list',        ['*']],

    // Laporan
    ['GET',  '/rekap',                  'rekap_unit',          ['bsu', 'utama']],
    ['GET',  '/dashboard',              'dashboard',           ['utama']],
];
