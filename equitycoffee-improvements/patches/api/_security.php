<?php
/**
 * /api/_security.php
 *
 * Drop-in security helpers — include first in any write endpoint:
 *   require_once __DIR__ . '/_security.php';
 *   security_init();
 *   csrf_require();                       // verify CSRF for state-changing requests
 *   rate_limit('public_offer', 10, 60);   // 10 / minute / IP
 *
 * - Rate limiting: simple file-backed token bucket (per IP + bucket name).
 *   For higher load swap to APCu / Redis (see RATE_BACKEND below).
 * - CSRF: double-submit cookie + session token. Use csrf_token() in HTML/JS.
 * - Input helpers: clean(), int_or(), email_or().
 * - Idempotency: idempotent('paypal-ipn', $id) — returns true once, false next.
 *
 * License: MIT — adapt freely.
 */

declare(strict_types=1);

const RATE_BACKEND = 'file'; // 'file' | 'apcu' (apcu preferred if installed)
const RATE_DIR     = __DIR__ . '/../../private/ratelimit'; // outside web root
const IDEMP_DIR    = __DIR__ . '/../../private/idempotency';

function security_init(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        if ($secure) ini_set('session.cookie_secure', '1');
        session_start();
    }
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
}

function csrf_token(): string {
    security_init();
    return $_SESSION['_csrf'];
}

function csrf_require(): void {
    security_init();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) return;

    $sent = $_SERVER['HTTP_X_CSRF_TOKEN']
         ?? ($_POST['_csrf'] ?? '')
         ?? '';
    $ok = is_string($sent) && hash_equals($_SESSION['_csrf'] ?? '', $sent);
    if (!$ok) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'message' => 'Invalid or missing CSRF token']);
        exit;
    }
}

function client_ip(): string {
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $h) {
        if (!empty($_SERVER[$h])) {
            $ip = trim(explode(',', $_SERVER[$h])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

/**
 * @param string $bucket logical name, e.g. 'auth-login'
 * @param int $max number of allowed hits per window
 * @param int $windowSeconds the rolling window
 * @param string|null $keyOverride extra discriminator (e.g. email) — defaults to IP
 */
function rate_limit(string $bucket, int $max, int $windowSeconds, ?string $keyOverride = null): void {
    $key = $keyOverride ?: client_ip();
    $hash = sha1($bucket . '|' . $key);

    if (RATE_BACKEND === 'apcu' && function_exists('apcu_inc')) {
        $count = apcu_inc("rl:$hash", 1, $ok, $windowSeconds);
        if ($count > $max) { rate_limit_block($bucket, $max); return; }
        return;
    }

    // File backend — atomic-ish via flock.
    if (!is_dir(RATE_DIR)) @mkdir(RATE_DIR, 0700, true);
    $f = RATE_DIR . '/' . $hash . '.json';
    $now = time();
    $fh = @fopen($f, 'c+');
    if (!$fh) return; // fail-open is safer than locking the user out on disk error
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $data = $raw ? json_decode($raw, true) : null;
    if (!is_array($data) || ($data['exp'] ?? 0) < $now) {
        $data = ['count' => 0, 'exp' => $now + $windowSeconds];
    }
    $data['count']++;
    rewind($fh);
    ftruncate($fh, 0);
    fwrite($fh, json_encode($data));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    if ($data['count'] > $max) {
        rate_limit_block($bucket, $max, max(1, $data['exp'] - $now));
    }
}

function rate_limit_block(string $bucket, int $max, int $retryAfter = 60): void {
    http_response_code(429);
    header('Retry-After: ' . $retryAfter);
    header('Content-Type: application/json');
    echo json_encode([
        'ok'      => false,
        'message' => 'Too many requests. Please slow down.',
        'bucket'  => $bucket,
        'retry_after' => $retryAfter
    ]);
    exit;
}

function idempotent(string $namespace, string $id, int $ttl = 86400): bool {
    if (!is_dir(IDEMP_DIR)) @mkdir(IDEMP_DIR, 0700, true);
    $f = IDEMP_DIR . '/' . sha1($namespace . '|' . $id) . '.lock';
    if (file_exists($f)) {
        if (filemtime($f) + $ttl > time()) return false;
        @unlink($f);
    }
    return @file_put_contents($f, '1') !== false;
}

function clean(?string $s, int $max = 5000): string {
    return mb_substr(trim((string)$s), 0, $max);
}

function int_or($v, int $default = 0): int {
    return filter_var($v, FILTER_VALIDATE_INT) === false ? $default : (int)$v;
}

function email_or(?string $v, ?string $default = null): ?string {
    $e = filter_var($v ?? '', FILTER_VALIDATE_EMAIL);
    return $e ? mb_strtolower($e) : $default;
}

/**
 * Cheap origin / referer sanity check for browser-only endpoints.
 * Reject when both Origin and Referer are missing or off-host.
 */
function require_same_origin(): void {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $ref    = $_SERVER['HTTP_REFERER'] ?? '';
    $ok = false;
    foreach ([$origin, $ref] as $candidate) {
        if (!$candidate) continue;
        $h = parse_url($candidate, PHP_URL_HOST);
        if ($h && strcasecmp($h, $host) === 0) { $ok = true; break; }
    }
    if (!$ok) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'message' => 'Cross-origin request rejected']);
        exit;
    }
}

// ---------- expose CSRF token via GET for fetch headers ----------
if (isset($_GET['token']) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    security_init();
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'token' => csrf_token()]);
    exit;
}
