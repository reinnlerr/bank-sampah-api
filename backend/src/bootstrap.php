<?php
declare(strict_types=1);

ini_set('display_errors', '0');          // error PHP jangan dicetak, nanti merusak JSON
ini_set('serialize_precision', '-1');    // 1.9 tetap tampil 1.9 (bukan 1.899999)
error_reporting(E_ALL);

require __DIR__ . '/core.php';
require __DIR__ . '/money.php';
require __DIR__ . '/jwt.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
foreach (glob(__DIR__ . '/handlers/*.php') as $file) {
    require $file;
}

date_default_timezone_set((string)config('timezone'));

// Warning/notice PHP -> dijadikan exception supaya tercatat sebagai error 500 (bukan lolos diam-diam)
set_error_handler(function ($no, $str, $file, $line) {
    if ($no & (E_DEPRECATED | E_USER_DEPRECATED)) {
        return true;
    }
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new ErrorException($str, 0, $no, $file, $line);
});

// CORS (biar frontend di domain/port lain boleh memanggil API ini)
header('Access-Control-Allow-Origin: ' . config('cors_origin'));
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Max-Age: 86400');

try {
    dispatch(require __DIR__ . '/routes.php');
} catch (ApiException $e) {
    $payload = ['status' => 'error', 'message' => $e->getMessage()];
    if ($e->errors) {
        $payload['errors'] = $e->errors;
    }
    send_json($e->status, $payload);
} catch (Throwable $e) {
    error_log('[bank-sampah] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $payload = ['status' => 'error', 'message' => 'Terjadi kesalahan pada server'];
    if (config('debug')) {
        $payload['debug'] = get_class($e) . ': ' . $e->getMessage();
    }
    send_json(500, $payload);
}
