<?php
declare(strict_types=1);

/**
 * Inti: error API, response JSON, baca input, validasi, router.
 * Ditulis kompatibel PHP 7.4+.
 */

class ApiException extends Exception
{
    /** @var int */
    public $status;
    /** @var array */
    public $errors;

    public function __construct(int $status, string $message, array $errors = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errors = $errors;
    }
}

function config(string $key, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
    }
    return array_key_exists($key, $cfg) ? $cfg[$key] : $default;
}

// ---------------------------------------------------------------
// Response
// ---------------------------------------------------------------

function send_json(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

/** Response sukses: {status:"success", message, data, meta?} */
function ok($data = null, string $message = 'OK', int $status = 200, ?array $meta = null): void
{
    $payload = ['status' => 'success', 'message' => $message, 'data' => $data];
    if ($meta !== null) {
        $payload['meta'] = $meta;
    }
    send_json($status, $payload);
}

// ---------------------------------------------------------------
// Input
// ---------------------------------------------------------------

/** Body request sebagai array. Utamanya JSON, form biasa juga boleh. */
function request_body(): array
{
    static $body = null;
    if ($body !== null) {
        return $body;
    }
    $body = [];
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $body = $json;
        } elseif (!empty($_POST)) {
            $body = $_POST;
        } else {
            throw new ApiException(400, 'Body harus berupa JSON yang valid');
        }
    } elseif (!empty($_POST)) {
        $body = $_POST;
    }
    return $body;
}

/** [page, limit, offset] dari query string ?page=&limit= */
function paging(): array
{
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? 20);
    if ($limit < 1) {
        $limit = 20;
    }
    if ($limit > 100) {
        $limit = 100;
    }
    return [$page, $limit, ($page - 1) * $limit];
}

function paging_meta(int $page, int $limit, int $total): array
{
    return [
        'page'        => $page,
        'limit'       => $limit,
        'total'       => $total,
        'total_pages' => (int)ceil($total / $limit),
    ];
}

// ---------------------------------------------------------------
// Validasi (gagal -> HTTP 422)
// ---------------------------------------------------------------

function v_fail(string $field, string $msg): void
{
    throw new ApiException(422, $msg, [$field => $msg]);
}

function v_str(array $src, string $key, int $max, bool $required = true, ?string $label = null): ?string
{
    $label = $label ?? $key;
    $v = $src[$key] ?? null;
    if ($v === null || (is_string($v) && trim($v) === '')) {
        if ($required) {
            v_fail($label, "$label wajib diisi");
        }
        return null;
    }
    if (!is_string($v) && !is_int($v) && !is_float($v)) {
        v_fail($label, "$label harus berupa teks");
    }
    $v = trim((string)$v);
    if (mb_strlen($v) > $max) {
        v_fail($label, "$label maksimal $max karakter");
    }
    return $v;
}

/** ID (bilangan bulat >= 1). */
function v_id(array $src, string $key, bool $required = true, ?string $label = null): ?int
{
    $label = $label ?? $key;
    $v = $src[$key] ?? null;
    if ($v === null || $v === '') {
        if ($required) {
            v_fail($label, "$label wajib diisi");
        }
        return null;
    }
    if (is_string($v) && ctype_digit($v)) {
        $v = (int)$v;
    }
    if (!is_int($v) || $v < 1) {
        v_fail($label, "$label tidak valid");
    }
    return $v;
}

/** true/false/1/0 -> 1 atau 0 */
function v_flag(array $src, string $key): int
{
    $v = $src[$key] ?? null;
    if ($v === true || $v === 1 || $v === '1' || $v === 'true') {
        return 1;
    }
    if ($v === false || $v === 0 || $v === '0' || $v === 'false') {
        return 0;
    }
    v_fail($key, "$key harus true atau false");
    return 0;
}

/** Tanggal YYYY-MM-DD */
function v_date(array $src, string $key): ?string
{
    $v = $src[$key] ?? null;
    if ($v === null || $v === '') {
        return null;
    }
    $d = is_string($v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
    if (!$d || $d->format('Y-m-d') !== $v) {
        v_fail($key, "$key harus berformat YYYY-MM-DD");
    }
    return $v;
}

/** Nomor HP Indonesia -> bentuk 08xxxxxxxxxx */
function normalize_hp(string $raw, string $label = 'no_hp'): string
{
    $s = preg_replace('/[\s\-\.\(\)]/', '', $raw);
    if (strpos($s, '+62') === 0) {
        $s = '0' . substr($s, 3);
    } elseif (strpos($s, '62') === 0) {
        $s = '0' . substr($s, 2);
    }
    if (!preg_match('/^08\d{8,12}$/', $s)) {
        v_fail($label, "$label tidak valid (contoh: 081234567890)");
    }
    return $s;
}

function v_pin(array $src, string $key): string
{
    $pin = v_str($src, $key, 20);
    $min = (int)config('pin_min');
    $max = (int)config('pin_max');
    if (!preg_match('/^\d{' . $min . ',' . $max . '}$/', (string)$pin)) {
        v_fail($key, "$key harus $min-$max digit angka (kirim sebagai string, contoh \"123456\")");
    }
    return (string)$pin;
}

// ---------------------------------------------------------------
// Router
// ---------------------------------------------------------------

/** Path request relatif terhadap folder public/, contoh "/auth/login" */
function route_path(): string
{
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $uri = rawurldecode((string)$uri);
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if ($base !== '' && strpos($uri, $base) === 0) {
        $uri = substr($uri, strlen($base));
    }
    $uri = preg_replace('#^/index\.php#', '', $uri);
    return '/' . trim((string)$uri, '/');
}

/**
 * $routes: [ [METHOD, '/pola/{id}', 'nama_fungsi', ['role',...] atau null (publik)] ]
 * Handler dipanggil sebagai nama_fungsi($user, $params).
 */
function dispatch(array $routes): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    $path = route_path();
    $pathMatched = false;

    foreach ($routes as $route) {
        list($m, $pattern, $handler, $roles) = $route;
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[0-9]+)', $pattern) . '$#';
        if (!preg_match($regex, $path, $mm)) {
            continue;
        }
        $pathMatched = true;
        if ($m !== $method) {
            continue;
        }
        $params = [];
        foreach ($mm as $k => $v) {
            if (is_string($k)) {
                $params[$k] = (int)$v;
            }
        }
        $user = $roles === null ? null : auth_require($roles);
        $handler($user, $params);
        return;
    }

    if ($pathMatched) {
        throw new ApiException(405, 'Method tidak diizinkan untuk endpoint ini');
    }
    throw new ApiException(404, 'Endpoint tidak ditemukan: ' . $path);
}
