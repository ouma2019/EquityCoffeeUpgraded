<?php
/**
 * /api/v1/_lib.php — helpers shared by all v1 endpoints.
 *
 * Concerns: API key auth, JSON output, pagination, scope checks, request IDs,
 * input parsing, plan-aware rate limiting, OpenAPI-friendly error shape.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../inc/config.php';
require_once __DIR__ . '/../_security.php';

function v1_pdo(): PDO {
    static $p;
    if ($p) return $p;
    $p = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_EMULATE_PREPARES => false,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    return $p;
}

function v1_request_id(): string {
    static $id;
    return $id ?: ($id = bin2hex(random_bytes(8)));
}

function v1_json($data, int $status = 200, array $extraHeaders = []): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Request-Id: ' . v1_request_id());
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Idempotency-Key');
    foreach ($extraHeaders as $k => $v) header("$k: $v");
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function v1_error(string $code, string $message, int $status = 400, array $extra = []): never {
    v1_json([
        'ok' => false,
        'error' => array_merge([
            'code' => $code,
            'message' => $message,
            'request_id' => v1_request_id(),
        ], $extra),
    ], $status);
}

/**
 * Parse Authorization: Bearer <key> or X-API-Key header.
 * Validates against ec_api_keys table and returns the row or aborts 401.
 */
function v1_require_key(array $requiredScopes = []): array {
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $key = '';
    if (preg_match('/Bearer\s+(\S+)/i', $hdr, $m)) $key = $m[1];
    elseif (!empty($_SERVER['HTTP_X_API_KEY'])) $key = $_SERVER['HTTP_X_API_KEY'];

    if (!$key || !preg_match('/^ec_(live|test)_[A-Za-z0-9]{24,64}$/', $key)) {
        v1_error('UNAUTHENTICATED', 'Missing or malformed API key. Use Authorization: Bearer ec_live_…', 401);
    }

    $hash = hash('sha256', $key);
    $stmt = v1_pdo()->prepare("
        SELECT k.*, c.id AS company_id, c.name AS company_name, c.country
        FROM ec_api_keys k
        LEFT JOIN ec_companies c ON c.id = k.company_id
        WHERE k.key_hash = :h AND k.revoked_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([':h' => $hash]);
    $row = $stmt->fetch();
    if (!$row) v1_error('UNAUTHENTICATED', 'Invalid or revoked API key.', 401);

    // Scope enforcement
    $scopes = array_filter(array_map('trim', explode(',', (string)($row['scopes'] ?? ''))));
    foreach ($requiredScopes as $needed) {
        if (!in_array($needed, $scopes, true) && !in_array('admin', $scopes, true)) {
            v1_error('INSUFFICIENT_SCOPE', "Key lacks required scope: $needed", 403, ['required' => $needed]);
        }
    }

    // Plan-aware rate limit (max calls/min): default 60 for free, 600 pro, 6000 enterprise
    $plan = $row['plan'] ?? 'free';
    $cap = ['free' => 60, 'pro' => 600, 'enterprise' => 6000][$plan] ?? 60;
    rate_limit('apiv1:' . $row['id'], $cap, 60);

    // Last-used touch (best-effort, ignore lock errors)
    try {
        v1_pdo()->prepare("UPDATE ec_api_keys SET last_used_at = NOW(), call_count = call_count + 1 WHERE id = :id")
            ->execute([':id' => $row['id']]);
    } catch (Throwable $e) {}

    return $row;
}

function v1_pagination(): array {
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 25)));
    return [$page, $perPage, ($page - 1) * $perPage];
}

function v1_meta(int $total, int $page, int $perPage): array {
    return [
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int)ceil($total / max(1, $perPage)),
    ];
}

function v1_body(): array {
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') return $_POST ?? [];
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}

function v1_iso(?string $dt): ?string {
    return $dt ? date('c', strtotime($dt)) : null;
}

function v1_handle_options(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Idempotency-Key');
        header('Access-Control-Max-Age: 86400');
        http_response_code(204);
        exit;
    }
}

function v1_method_in(array $allowed): void {
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($m, $allowed, true)) {
        v1_error('METHOD_NOT_ALLOWED', "Allowed: " . implode(', ', $allowed), 405,
            ['allow' => $allowed]);
    }
}
