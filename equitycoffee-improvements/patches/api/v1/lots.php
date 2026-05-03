<?php
/** /api/v1/lots.php — list & get coffee lots. Public read with optional auth. */

declare(strict_types=1);

function v1_lots(?string $id): void {
    v1_method_in(['GET']);

    // Auth optional for read; gives higher rate limit + non-public price visibility.
    $key = null;
    try { $key = v1_require_key(['read:lots']); } catch (Throwable $e) {
        // fall through as anonymous read with stricter limits
        rate_limit('apiv1pub:lots', 30, 60);
    }

    if ($id) { v1_lots_get((int)$id); return; }

    [$page, $perPage, $offset] = v1_pagination();
    $where = ["status IN ('published','active','live')"];
    $params = [];

    foreach (['origin','process','varietal','grade'] as $f) {
        if (!empty($_GET[$f])) {
            $where[] = $f === 'origin'
                ? 'origin_country = :origin'
                : "$f = :$f";
            $params[":$f"] = $_GET[$f];
        }
    }
    if (!empty($_GET['min_score'])) {
        $where[] = 'cupping_score >= :ms';
        $params[':ms'] = (float)$_GET['min_score'];
    }
    if (!empty($_GET['available'])) {
        $where[] = 'available_qty > 0';
    }
    if (!empty($_GET['eudr'])) {
        $where[] = 'eudr_status = :eudr';
        $params[':eudr'] = $_GET['eudr'];
    }
    if (!empty($_GET['q'])) {
        $where[] = 'MATCH(title, description, varietal, process) AGAINST (:q IN NATURAL LANGUAGE MODE)';
        $params[':q'] = $_GET['q'];
    }

    $w = implode(' AND ', $where);
    $cnt = v1_pdo()->prepare("SELECT COUNT(*) FROM ec_lots WHERE $w");
    $cnt->execute($params);
    $total = (int)$cnt->fetchColumn();

    $sql = "SELECT id, slug, title, origin_country, region, varietal, process, grade,
                   cupping_score, available_qty, qty_unit, price_per_lb, currency,
                   eudr_status, sample_available, supplier_id, cover_image,
                   created_at, updated_at
            FROM ec_lots WHERE $w
            ORDER BY created_at DESC
            LIMIT $perPage OFFSET $offset";
    $stmt = v1_pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $base = 'https://equitycoffee.coffee';
    $data = array_map(fn($r) => [
        'id' => (int)$r['id'],
        'slug' => $r['slug'],
        'title' => $r['title'],
        'url' => $base . '/lot/' . ($r['slug'] ?: 'lot') . '-' . $r['id'],
        'origin' => ['country' => $r['origin_country'], 'region' => $r['region']],
        'varietal' => $r['varietal'],
        'process' => $r['process'],
        'grade' => $r['grade'],
        'cupping_score' => $r['cupping_score'] !== null ? (float)$r['cupping_score'] : null,
        'available' => ['qty' => (float)$r['available_qty'], 'unit' => $r['qty_unit']],
        'price' => $key ? [
            'amount' => $r['price_per_lb'] !== null ? (float)$r['price_per_lb'] : null,
            'currency' => $r['currency'] ?: 'USD',
            'unit' => 'lb',
        ] : ['on_request' => true],
        'eudr_status' => $r['eudr_status'],
        'sample_available' => (bool)$r['sample_available'],
        'supplier_id' => (int)$r['supplier_id'],
        'cover_image' => $r['cover_image'] ? "$base/{$r['cover_image']}" : null,
        'created_at' => v1_iso($r['created_at']),
        'updated_at' => v1_iso($r['updated_at']),
    ], $rows);

    v1_json([
        'ok' => true,
        'data' => $data,
        'meta' => v1_meta($total, $page, $perPage),
    ]);
}

function v1_lots_get(int $id): void {
    $stmt = v1_pdo()->prepare("SELECT * FROM ec_lots WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $r = $stmt->fetch();
    if (!$r) v1_error('NOT_FOUND', 'Lot not found.', 404);

    $base = 'https://equitycoffee.coffee';
    v1_json([
        'ok' => true,
        'data' => [
            'id' => (int)$r['id'],
            'slug' => $r['slug'] ?? null,
            'title' => $r['title'] ?? null,
            'description' => $r['description'] ?? null,
            'url' => $base . '/lot/' . ($r['slug'] ?: 'lot') . '-' . $r['id'],
            'origin' => [
                'country' => $r['origin_country'] ?? null,
                'region'  => $r['region'] ?? null,
                'farm'    => $r['farm_name'] ?? null,
                'altitude_m' => $r['altitude_m'] ?? null,
            ],
            'varietal' => $r['varietal'] ?? null,
            'process'  => $r['process'] ?? null,
            'grade'    => $r['grade'] ?? null,
            'cupping_score' => isset($r['cupping_score']) ? (float)$r['cupping_score'] : null,
            'flavor_notes' => $r['flavor_notes'] ?? null,
            'available' => [
                'qty' => isset($r['available_qty']) ? (float)$r['available_qty'] : 0,
                'unit' => $r['qty_unit'] ?? 'kg',
            ],
            'price' => [
                'amount' => isset($r['price_per_lb']) ? (float)$r['price_per_lb'] : null,
                'currency' => $r['currency'] ?? 'USD',
                'unit' => 'lb',
                'incoterm' => $r['incoterm'] ?? 'FOB',
                'port' => $r['port_of_loading'] ?? null,
            ],
            'eudr_status' => $r['eudr_status'] ?? null,
            'certifications' => $r['certifications'] ? array_filter(array_map('trim', explode(',', $r['certifications']))) : [],
            'sample_available' => !empty($r['sample_available']),
            'supplier_id' => isset($r['supplier_id']) ? (int)$r['supplier_id'] : null,
            'created_at' => v1_iso($r['created_at'] ?? null),
            'updated_at' => v1_iso($r['updated_at'] ?? null),
        ],
    ]);
}
