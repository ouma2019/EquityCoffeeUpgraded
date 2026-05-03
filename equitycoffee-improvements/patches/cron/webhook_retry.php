<?php
/** /cron/webhook_retry.php — retry failed webhook deliveries with exponential backoff. */
declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$now = date('Y-m-d H:i:s');
$rows = $pdo->prepare("
    SELECT d.*, w.url, w.secret
    FROM ec_webhook_deliveries d
    JOIN ec_webhooks w ON w.id = d.webhook_id AND w.revoked_at IS NULL
    WHERE d.delivered_at IS NULL
      AND d.attempts < 8
      AND (d.next_retry_at IS NULL OR d.next_retry_at <= :now)
    ORDER BY d.id ASC LIMIT 100
");
$rows->execute([':now' => $now]);
$count = 0;
while ($r = $rows->fetch()) {
    $sig = hash_hmac('sha256', $r['payload'], $r['secret']);
    $ch = curl_init($r['url']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $r['payload'],
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-EC-Signature: sha256=' . $sig,
            'X-EC-Event: ' . $r['event'],
            'X-EC-Retry: ' . ((int)$r['attempts'] + 1),
            'User-Agent: EquityCoffee-Webhooks/1.0 (retry)',
        ],
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $start = microtime(true);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = $res === false ? curl_error($ch) : null;
    curl_close($ch);
    $delivered = ($code >= 200 && $code < 300);
    $attempts = (int)$r['attempts'] + 1;
    $next = null;
    if (!$delivered && $attempts < 8) {
        // 60s, 5m, 30m, 2h, 6h, 12h, 24h
        $backoff = [60, 300, 1800, 7200, 21600, 43200, 86400][$attempts - 1] ?? 86400;
        $next = date('Y-m-d H:i:s', time() + $backoff);
    }
    $pdo->prepare("UPDATE ec_webhook_deliveries
                   SET attempts=:a, http_status=:s, error=:e, latency_ms=:l, delivered_at=:da, next_retry_at=:nr
                   WHERE id=:id")
        ->execute([
            ':a' => $attempts, ':s' => $code, ':e' => $err,
            ':l' => (int)round((microtime(true)-$start)*1000),
            ':da' => $delivered ? $now : null,
            ':nr' => $next,
            ':id' => $r['id'],
        ]);
    $count++;
}
echo "retried $count\n";
