<?php
/** /api/push_subscribe.php — store a Web Push subscription for the current user. */
declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/_security.php';

security_init();
require_same_origin();
csrf_require();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }

$uid = $_SESSION['user_id'] ?? null;
if (!$uid) { http_response_code(401); echo json_encode(['ok'=>false]); exit; }

$body = json_decode(file_get_contents('php://input') ?: '{}', true);
$endpoint = $body['endpoint'] ?? null;
$keys = $body['keys'] ?? [];
if (!$endpoint || empty($keys['p256dh']) || empty($keys['auth'])) {
    http_response_code(422); echo json_encode(['ok' => false, 'message' => 'Invalid subscription']); exit;
}

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->prepare("INSERT INTO ec_push_subscriptions (user_id, endpoint, p256dh, auth, user_agent, created_at)
               VALUES (:u, :e, :p, :a, :ua, NOW())
               ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), p256dh=VALUES(p256dh), auth=VALUES(auth)")
    ->execute([
        ':u' => $uid, ':e' => $endpoint,
        ':p' => $keys['p256dh'], ':a' => $keys['auth'],
        ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
    ]);

header('Content-Type: application/json');
echo json_encode(['ok' => true]);
