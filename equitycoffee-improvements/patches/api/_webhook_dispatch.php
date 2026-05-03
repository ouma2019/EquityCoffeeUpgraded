<?php
/**
 * /api/_webhook_dispatch.php — fire signed webhooks to subscribers + queue retry on failure.
 *  Use:    require_once __DIR__ . '/_webhook_dispatch.php';
 *          ec_webhook_fire('lot.created', ['lot_id' => 42, ...]);
 *
 *  Failures are persisted to ec_webhook_deliveries and retried by cron/webhook_retry.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../inc/config.php';

function ec_webhook_pdo(): PDO {
    static $p;
    if ($p) return $p;
    $p = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    return $p;
}

function ec_webhook_fire(string $event, array $payload): void {
    try {
        $stmt = ec_webhook_pdo()->prepare("
            SELECT id, company_id, url, secret, events FROM ec_webhooks
            WHERE revoked_at IS NULL
              AND (FIND_IN_SET(:e, events) > 0 OR FIND_IN_SET('*', events) > 0)
        ");
        $stmt->execute([':e' => $event]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) { error_log('[webhook] '.$e->getMessage()); return; }

    foreach ($rows as $r) {
        $body = json_encode([
            'id' => bin2hex(random_bytes(8)),
            'event' => $event,
            'sent_at' => date('c'),
            'data' => $payload,
        ]);
        $sig = hash_hmac('sha256', $body, $r['secret']);
        $code = 0; $err = null; $ms = 0;
        $start = microtime(true);
        $ch = curl_init($r['url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-EC-Signature: sha256=' . $sig,
                'X-EC-Event: ' . $event,
                'User-Agent: EquityCoffee-Webhooks/1.0',
            ],
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($res === false) $err = curl_error($ch);
        curl_close($ch);
        $ms = (int)round((microtime(true) - $start) * 1000);

        $delivered = ($code >= 200 && $code < 300);
        try {
            ec_webhook_pdo()->prepare("
                INSERT INTO ec_webhook_deliveries (webhook_id, event, payload, http_status, error, latency_ms, delivered_at, next_retry_at, attempts)
                VALUES (:w, :e, :p, :s, :err, :ms, :da, :nr, 1)
            ")->execute([
                ':w' => $r['id'], ':e' => $event, ':p' => $body,
                ':s' => $code, ':err' => $err, ':ms' => $ms,
                ':da' => $delivered ? date('Y-m-d H:i:s') : null,
                ':nr' => $delivered ? null : date('Y-m-d H:i:s', time() + 60),
            ]);
            ec_webhook_pdo()->prepare("UPDATE ec_webhooks SET last_status=:s, last_at=NOW() WHERE id=:id")
                ->execute([':s' => $code, ':id' => $r['id']]);
        } catch (Throwable $e) { error_log('[webhook-log] '.$e->getMessage()); }
    }
}
