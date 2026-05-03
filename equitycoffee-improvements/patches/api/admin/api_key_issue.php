<?php
/**
 * /api/admin/api_key_issue.php — admin issues API keys.
 *
 *   POST { company_id, label, plan: 'free|pro|enterprise', scopes: [..] }
 *      → returns { id, key } where `key` is the ONLY copy you'll ever see (we hash & store).
 *
 * Scopes: read:lots, read:offers, read:suppliers, read:intelligence,
 *         copilot:search, eudr:write, webhooks:write, admin
 */
declare(strict_types=1);
require_once __DIR__ . '/../../inc/config.php';
require_once __DIR__ . '/../../inc/auth.php';   // expects requireRole('admin') or similar
require_once __DIR__ . '/../_security.php';

security_init();
csrf_require();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }

// require admin
if (function_exists('requireRole')) requireRole('admin');
elseif (($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); exit; }

$body = json_decode(file_get_contents('php://input') ?: '{}', true);
$company_id = (int)($body['company_id'] ?? 0);
$label = trim((string)($body['label'] ?? 'API key'));
$plan = $body['plan'] ?? 'free';
$scopes = $body['scopes'] ?? ['read:lots','read:offers','read:suppliers'];
if (!in_array($plan, ['free','pro','enterprise'], true)) {
    http_response_code(422); echo json_encode(['ok'=>false,'message'=>'Bad plan']); exit;
}

// Generate key
$env = (defined('APP_ENV') && APP_ENV === 'test') ? 'test' : 'live';
$random = bin2hex(random_bytes(20));   // 40 hex chars
$key = "ec_{$env}_$random";
$prefix = substr($key, 0, 16);
$hash = hash('sha256', $key);

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$stmt = $pdo->prepare("INSERT INTO ec_api_keys (company_id, label, key_hash, key_prefix, plan, scopes, created_at)
                       VALUES (:c, :l, :h, :p, :pl, :s, NOW())");
$stmt->execute([
    ':c' => $company_id ?: null,
    ':l' => $label,
    ':h' => $hash,
    ':p' => $prefix,
    ':pl' => $plan,
    ':s' => implode(',', array_filter($scopes)),
]);

header('Content-Type: application/json');
echo json_encode([
    'ok' => true,
    'id' => (int)$pdo->lastInsertId(),
    'key' => $key,
    'prefix' => $prefix,
    'plan' => $plan,
    'scopes' => $scopes,
    'note' => 'Save this key now — it cannot be retrieved later. Only the prefix is stored visible.',
]);
