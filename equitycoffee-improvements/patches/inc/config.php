<?php
/**
 * /inc/config.php — hardened config loader (no fallback secrets).
 * Real DB credentials must live OUTSIDE the web root, e.g.:
 *
 *   /home/<USER>/private/ec-secrets.php
 *
 * Containing:
 *   <?php
 *   define('DB_HOST', 'localhost');
 *   define('DB_NAME', 'equiqvhk_equitycoffee');
 *   define('DB_USER', 'equiqvhk_robert');
 *   define('DB_PASS', getenv('EC_DB_PASS') ?: '__SET_IN_ENV__');
 *
 * If the secrets file isn't found, this file fails fast — that is the desired behavior.
 */

declare(strict_types=1);

// 1) Canonical API helpers (json_out, error handler, etc.)
$apiCfg = __DIR__ . '/../api/config.php';
if (file_exists($apiCfg)) require_once $apiCfg;

// 2) Try multiple locations for the secrets file in priority order.
//    The first existing file wins.
$candidates = [];

// Preferred: outside the web root, sibling of public_html
$candidates[] = realpath(__DIR__ . '/../../private/ec-secrets.php');
$candidates[] = getenv('EC_SECRETS_FILE') ?: null;
// Legacy (if you can't move it yet): inc/config.local.php
$candidates[] = __DIR__ . '/config.local.php';

$loaded = false;
foreach ($candidates as $path) {
    if ($path && file_exists($path) && is_readable($path)) {
        require_once $path;
        $loaded = true;
        break;
    }
}

// 3) Fail fast if any required constant is missing.
$required = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'];
$missing = array_filter($required, fn($c) => !defined($c));

if (!$loaded || $missing) {
    http_response_code(500);
    if (php_sapi_name() !== 'cli') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'message' => 'Server misconfiguration. Please contact support.',
        ]);
    }
    error_log('[ec-config] Missing secrets file or constants: ' . implode(',', $missing));
    exit;
}

// 4) Optional: harden runtime
if (!ini_get('expose_php')) ini_set('expose_php', '0');
date_default_timezone_set(defined('APP_TZ') ? APP_TZ : 'UTC');
