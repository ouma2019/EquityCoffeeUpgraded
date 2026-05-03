<?php
/**
 * /api/v1/webhooks.php — webhook subscription CRUD.
 *  GET    /api/v1/webhooks                 → list
 *  POST   /api/v1/webhooks                 → create  { url, events:[], secret? }
 *  DELETE /api/v1/webhooks/{id}            → revoke
 */
declare(strict_types=1);

function v1_webhooks(?string $id): void {
    $key = v1_require_key(['webhooks:write']);
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($m === 'GET' && $id === null) {
        $stmt = v1_pdo()->prepare("SELECT id, url, events, last_status, last_at, created_at
                                   FROM ec_webhooks WHERE company_id=:c AND revoked_at IS NULL ORDER BY id DESC");
        $stmt->execute([':c' => $key['company_id']]);
        v1_json(['ok' => true, 'data' => array_map(fn($r) => [
            'id' => (int)$r['id'],
            'url' => $r['url'],
            'events' => array_filter(array_map('trim', explode(',', (string)$r['events']))),
            'last_status' => $r['last_status'] !== null ? (int)$r['last_status'] : null,
            'last_at' => v1_iso($r['last_at']),
            'created_at' => v1_iso($r['created_at']),
        ], $stmt->fetchAll())]);
    }

    if ($m === 'POST' && $id === null) {
        $b = v1_body();
        $url = (string)($b['url'] ?? '');
        $events = $b['events'] ?? [];
        if (!filter_var($url, FILTER_VALIDATE_URL) || !str_starts_with($url, 'https://')) {
            v1_error('VALIDATION', 'url must be a valid https URL.', 422);
        }
        if (!is_array($events) || empty($events)) v1_error('VALIDATION', 'events must be a non-empty array.', 422);
        $secret = (string)($b['secret'] ?? bin2hex(random_bytes(24)));
        $stmt = v1_pdo()->prepare("INSERT INTO ec_webhooks (company_id, url, events, secret, created_at)
                                   VALUES (:c, :u, :e, :s, NOW())");
        $stmt->execute([':c' => $key['company_id'], ':u' => $url, ':e' => implode(',', $events), ':s' => $secret]);
        $newId = (int)v1_pdo()->lastInsertId();
        v1_json(['ok' => true, 'data' => [
            'id' => $newId, 'url' => $url, 'events' => $events,
            'secret' => $secret,
            'verify_note' => 'We sign each delivery with HMAC-SHA256 using this secret. Header: X-EC-Signature.',
        ]], 201);
    }

    if ($m === 'DELETE' && $id !== null) {
        $stmt = v1_pdo()->prepare("UPDATE ec_webhooks SET revoked_at=NOW() WHERE id=:id AND company_id=:c");
        $stmt->execute([':id' => (int)$id, ':c' => $key['company_id']]);
        v1_json(['ok' => true, 'revoked' => $stmt->rowCount() > 0]);
    }

    v1_error('METHOD_NOT_ALLOWED', 'Allowed: GET, POST, DELETE', 405);
}
