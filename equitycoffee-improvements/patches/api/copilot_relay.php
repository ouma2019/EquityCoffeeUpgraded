<?php
/**
 * /api/copilot_relay.php — session-authenticated relay for the AI Copilot widget.
 * Used by ec-copilot.js when no API key is configured client-side.
 *
 * Enforces:
 *   • valid logged-in session (your inc/auth.php session)
 *   • daily quota by plan (free 5/day, pro 200/day, enterprise unlimited)
 *   • forwards to /api/v1/copilot/search internally
 */

declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/_security.php';

security_init();
require_same_origin();
csrf_require();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'POST only']); exit;
}

$uid = $_SESSION['user_id'] ?? null;
if (!$uid) { http_response_code(401); header('Content-Type: application/json');
  echo json_encode(['ok' => false, 'message' => 'Sign in to use the AI Copilot.']); exit; }

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

// Plan & quota
$stmt = $pdo->prepare("SELECT plan FROM ec_users WHERE id=:id LIMIT 1");
$stmt->execute([':id' => $uid]);
$plan = (string)($stmt->fetchColumn() ?: 'free');
$caps = ['free' => 5, 'pro' => 200, 'enterprise' => 100000];
$cap  = $caps[$plan] ?? 5;

$today = date('Y-m-d');
$stmt = $pdo->prepare("SELECT COUNT(*) FROM ec_copilot_queries WHERE user_id=:u AND DATE(created_at)=:d");
$stmt->execute([':u' => $uid, ':d' => $today]);
$used = (int)$stmt->fetchColumn();

if ($used >= $cap) {
    http_response_code(429);
    header('Content-Type: application/json');
    echo json_encode([
        'ok' => false,
        'error' => ['code' => 'QUOTA_EXCEEDED', 'message' => "Daily Copilot quota reached for your $plan plan ($cap/day). Upgrade for more."],
    ]);
    exit;
}

// Forward request to internal v1 endpoint by including the lib directly.
// We bypass the API-key requirement by setting a synthetic key context.
$body = json_decode(file_get_contents('php://input') ?: '{}', true);
$q = trim((string)($body['query'] ?? ''));

require_once __DIR__ . '/v1/_lib.php';
require_once __DIR__ . '/v1/copilot.php';

// Synthetic API key context (so quota & logging still write)
$syntheticKey = [
    'id' => null,
    'company_id' => null,
    'plan' => $plan,
    'scopes' => 'copilot:search,read:lots',
];

// We need to bypass v1_require_key inside v1_copilot_search; instead, replicate the search:
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'POST';

// Patch: inject a body that v1_body() can read
$GLOBALS['EC_COPILOT_FORCED_BODY'] = ['query' => $q];

// Re-implement minimal flow inline to avoid header replays
$override = function() use ($pdo, $uid, $q) {
    if (mb_strlen($q) < 4) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => 'query too short']); exit;
    }
    // log
    $pdo->prepare("INSERT INTO ec_copilot_queries (user_id, query, matches_count, created_at)
                   VALUES (:u, :q, 0, NOW())")->execute([':u' => $uid, ':q' => $q]);
};
$override();

// Reuse v1_copilot_search by calling it with the synthetic key
try {
    v1_copilot_search($syntheticKey);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'Copilot temporarily unavailable.']);
}
