<?php
/**
 * /api/sse/notifications.php — Server-Sent Events stream for current user.
 * Pushes new ec_notifications rows in near-real-time without requiring Pusher/Ably.
 *
 * Client: const es = new EventSource('/api/sse/notifications.php', { withCredentials: true });
 *
 * NOTE: requires session-based auth (your existing inc/auth.php).
 *  - Long-poll style: keeps connection open up to ~50s to respect cPanel timeouts,
 *    client EventSource reconnects automatically.
 */

declare(strict_types=1);

ignore_user_abort(false);
set_time_limit(60);

require_once __DIR__ . '/../../inc/config.php';
require_once __DIR__ . '/../../inc/auth.php';

if (!function_exists('ec_current_user_id')) {
    // Adapt to whatever your auth.php exposes; fallback to session.
    function ec_current_user_id(): ?int {
        return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    }
}

$uid = ec_current_user_id();
if (!$uid) { http_response_code(401); exit; }

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');     // nginx
header('Connection: keep-alive');
@ini_set('output_buffering', 'off');
@ini_set('zlib.output_compression', '0');
while (ob_get_level()) ob_end_flush();

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$lastId = (int)($_SERVER['HTTP_LAST_EVENT_ID'] ?? ($_GET['since'] ?? 0));
$start = time();
$retryHint = 5000; // ms before client reconnects after disconnect
echo "retry: $retryHint\n\n"; @ob_flush(); @flush();

$stmt = $pdo->prepare("SELECT id, kind, title, body, link, created_at
                       FROM ec_notifications WHERE user_id=:u AND id > :s
                       ORDER BY id ASC LIMIT 50");

while (!connection_aborted() && (time() - $start) < 50) {
    $stmt->execute([':u' => $uid, ':s' => $lastId]);
    $rows = $stmt->fetchAll();
    foreach ($rows as $r) {
        $lastId = (int)$r['id'];
        echo "id: $lastId\n";
        echo 'event: notification' . "\n";
        echo 'data: ' . json_encode([
            'id' => $lastId,
            'kind' => $r['kind'],
            'title' => $r['title'],
            'body' => $r['body'],
            'link' => $r['link'],
            'created_at' => date('c', strtotime($r['created_at'])),
        ]) . "\n\n";
        @ob_flush(); @flush();
    }
    // Heartbeat to keep some proxies happy
    if (!$rows) {
        echo ": ping " . time() . "\n\n";
        @ob_flush(); @flush();
    }
    sleep(2);
}
exit;
