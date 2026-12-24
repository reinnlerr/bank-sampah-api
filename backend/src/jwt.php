<?php
declare(strict_types=1);

/**
 * Token login sederhana (JWT HS256), tanpa library tambahan.
 * Isi token cuma id user + masa berlaku; role/unit selalu dibaca ulang dari DB.
 */

function b64url_encode(string $d): string
{
    return rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
}

function b64url_decode(string $d): string
{
    $pad = (4 - strlen($d) % 4) % 4;
    return (string)base64_decode(strtr($d, '-_', '+/') . str_repeat('=', $pad));
}

function jwt_encode(array $payload): string
{
    $h = b64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $p = b64url_encode(json_encode($payload));
    $sig = b64url_encode(hash_hmac('sha256', "$h.$p", (string)config('jwt_secret'), true));
    return "$h.$p.$sig";
}

function jwt_decode(string $token): array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        throw new ApiException(401, 'Token tidak valid');
    }
    list($h, $p, $s) = $parts;
    $expected = b64url_encode(hash_hmac('sha256', "$h.$p", (string)config('jwt_secret'), true));
    if (!hash_equals($expected, $s)) {
        throw new ApiException(401, 'Token tidak valid');
    }
    $payload = json_decode(b64url_decode($p), true);
    if (!is_array($payload) || (int)($payload['exp'] ?? 0) < time()) {
        throw new ApiException(401, 'Sesi sudah berakhir, silakan login ulang');
    }
    return $payload;
}
