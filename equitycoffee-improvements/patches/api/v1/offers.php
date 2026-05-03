<?php
/** /api/v1/offers.php — list & get offers (price-on-request style, anonymized for free). */
declare(strict_types=1);

function v1_offers(?string $id): void {
    v1_method_in(['GET']);
    $key = null;
    try { $key = v1_require_key(['read:offers']); } catch (Throwable $e) {
        rate_limit('apiv1pub:offers', 30, 60);
    }

    if ($id) {
        $stmt = v1_pdo()->prepare("SELECT * FROM ec_offers WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$id]);
        $r = $stmt->fetch();
        if (!$r) v1_error('NOT_FOUND', 'Offer not found.', 404);

        v1_json(['ok' => true, 'data' => v1_offer_format($r, (bool)$key)]);
    }

    [$page, $perPage, $offset] = v1_pagination();
    $where = ["status IN ('open','published','active','live')"];
    $params = [];
    if (!empty($_GET['lot_id']))      { $where[] = 'lot_id = :lid';   $params[':lid']  = (int)$_GET['lot_id']; }
    if (!empty($_GET['origin']))      { $where[] = 'origin_country = :oc'; $params[':oc'] = $_GET['origin']; }
    if (!empty($_GET['min_qty']))     { $where[] = 'qty_kg >= :mq';   $params[':mq']   = (float)$_GET['min_qty']; }
    if (!empty($_GET['available_before'])) {
        $where[] = 'available_until <= :ab'; $params[':ab'] = $_GET['available_before'];
    }
    $w = implode(' AND ', $where);

    $cnt = v1_pdo()->prepare("SELECT COUNT(*) FROM ec_offers WHERE $w");
    $cnt->execute($params);
    $total = (int)$cnt->fetchColumn();

    $sql = "SELECT * FROM ec_offers WHERE $w ORDER BY created_at DESC LIMIT $perPage OFFSET $offset";
    $stmt = v1_pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    v1_json([
        'ok' => true,
        'data' => array_map(fn($r) => v1_offer_format($r, (bool)$key), $rows),
        'meta' => v1_meta($total, $page, $perPage),
    ]);
}

function v1_offer_format(array $r, bool $authed): array {
    $base = 'https://equitycoffee.coffee';
    return [
        'id' => (int)$r['id'],
        'slug' => $r['slug'] ?? null,
        'lot_id' => isset($r['lot_id']) ? (int)$r['lot_id'] : null,
        'title' => $r['title'] ?? null,
        'origin' => $r['origin_country'] ?? null,
        'qty_kg' => isset($r['qty_kg']) ? (float)$r['qty_kg'] : null,
        'min_qty_kg' => isset($r['min_qty_kg']) ? (float)$r['min_qty_kg'] : null,
        'price' => $authed ? [
            'amount' => isset($r['price_per_lb']) ? (float)$r['price_per_lb'] : null,
            'currency' => $r['currency'] ?? 'USD',
            'unit' => 'lb',
            'incoterm' => $r['incoterm'] ?? null,
        ] : ['on_request' => true],
        'available_until' => v1_iso($r['available_until'] ?? null),
        'sample_available' => !empty($r['sample_available']),
        'eudr_status' => $r['eudr_status'] ?? null,
        'url' => $base . '/offer/' . (($r['slug'] ?? 'offer')) . '-' . $r['id'],
        'created_at' => v1_iso($r['created_at'] ?? null),
    ];
}
