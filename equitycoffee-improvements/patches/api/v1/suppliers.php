<?php
/** /api/v1/suppliers.php — supplier directory + trust-score detail. */
declare(strict_types=1);

function v1_suppliers(?string $slug, ?string $sub): void {
    v1_method_in(['GET']);
    rate_limit('apiv1pub:suppliers', 30, 60);

    if ($slug) {
        if ($sub === 'trust-score') { v1_supplier_trust_detail($slug); return; }
        v1_supplier_get($slug); return;
    }

    [$page, $perPage, $offset] = v1_pagination();
    $where = ['c.is_supplier = 1', 'COALESCE(c.public_profile,1) = 1'];
    $params = [];
    if (!empty($_GET['country'])) { $where[] = 'c.country = :co'; $params[':co'] = $_GET['country']; }
    if (!empty($_GET['min_trust'])) { $where[] = 't.score >= :mt'; $params[':mt'] = (int)$_GET['min_trust']; }
    if (!empty($_GET['q'])) {
        $where[] = 'MATCH(c.name, c.description) AGAINST (:q IN NATURAL LANGUAGE MODE)';
        $params[':q'] = $_GET['q'];
    }
    $w = implode(' AND ', $where);

    $cnt = v1_pdo()->prepare("SELECT COUNT(*) FROM ec_companies c
        LEFT JOIN ec_supplier_trust_scores t ON t.company_id = c.id
        WHERE $w");
    $cnt->execute($params);
    $total = (int)$cnt->fetchColumn();

    $sql = "SELECT c.id, c.slug, c.name, c.country, c.region, c.logo,
                   COALESCE(t.score,0) AS trust_score, t.computed_at
            FROM ec_companies c
            LEFT JOIN ec_supplier_trust_scores t ON t.company_id = c.id
            WHERE $w
            ORDER BY trust_score DESC, c.name ASC
            LIMIT $perPage OFFSET $offset";
    $stmt = v1_pdo()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $base = 'https://equitycoffee.coffee';
    $data = array_map(fn($r) => [
        'id' => (int)$r['id'],
        'slug' => $r['slug'],
        'name' => $r['name'],
        'country' => $r['country'],
        'region' => $r['region'] ?? null,
        'logo' => $r['logo'] ? "$base/{$r['logo']}" : null,
        'trust_score' => (int)$r['trust_score'],
        'trust_tier' => v1_trust_tier((int)$r['trust_score']),
        'profile_url' => "$base/supplier/{$r['slug']}",
    ], $rows);

    v1_json(['ok' => true, 'data' => $data, 'meta' => v1_meta($total, $page, $perPage)]);
}

function v1_supplier_get(string $slug): void {
    $stmt = v1_pdo()->prepare("
        SELECT c.*, COALESCE(t.score,0) AS trust_score, t.computed_at
        FROM ec_companies c
        LEFT JOIN ec_supplier_trust_scores t ON t.company_id = c.id
        WHERE c.slug = :s LIMIT 1");
    $stmt->execute([':s' => $slug]);
    $r = $stmt->fetch();
    if (!$r) v1_error('NOT_FOUND', 'Supplier not found.', 404);

    $base = 'https://equitycoffee.coffee';
    v1_json(['ok' => true, 'data' => [
        'id' => (int)$r['id'],
        'slug' => $r['slug'],
        'name' => $r['name'],
        'description' => $r['description'] ?? null,
        'country' => $r['country'],
        'region' => $r['region'] ?? null,
        'website' => $r['website'] ?? null,
        'logo' => $r['logo'] ? "$base/{$r['logo']}" : null,
        'verification_status' => $r['verification_status'] ?? 'none',
        'trust_score' => (int)$r['trust_score'],
        'trust_tier' => v1_trust_tier((int)$r['trust_score']),
        'trust_computed_at' => v1_iso($r['computed_at'] ?? null),
        'profile_url' => "$base/supplier/{$r['slug']}",
        'origins' => $r['origins'] ? array_filter(array_map('trim', explode(',', $r['origins']))) : [],
        'languages' => $r['languages'] ? array_filter(array_map('trim', explode(',', $r['languages']))) : [],
    ]]);
}

function v1_supplier_trust_detail(string $slug): void {
    $stmt = v1_pdo()->prepare("
        SELECT c.id, c.slug, c.name, c.country, t.*
        FROM ec_companies c
        LEFT JOIN ec_supplier_trust_scores t ON t.company_id = c.id
        WHERE c.slug = :s LIMIT 1");
    $stmt->execute([':s' => $slug]);
    $r = $stmt->fetch();
    if (!$r) v1_error('NOT_FOUND', 'Supplier not found.', 404);

    v1_json(['ok' => true, 'data' => [
        'company' => ['id' => (int)$r['id'], 'slug' => $r['slug'], 'name' => $r['name'], 'country' => $r['country']],
        'score' => (int)($r['score'] ?? 0),
        'tier'  => v1_trust_tier((int)($r['score'] ?? 0)),
        'breakdown' => [
            'verification' => (int)($r['verification_pts'] ?? 0),
            'documents'    => (int)($r['documents_pts'] ?? 0),
            'on_time'      => (int)($r['on_time_pts'] ?? 0),
            'disputes'     => (int)($r['dispute_pts'] ?? 0),
            'response'     => (int)($r['response_pts'] ?? 0),
            'repeat'       => (int)($r['repeat_pts'] ?? 0),
        ],
        'signals' => [
            'total_deals' => (int)($r['total_deals'] ?? 0),
            'on_time_shipments' => (int)($r['on_time_shipments'] ?? 0),
            'late_shipments' => (int)($r['late_shipments'] ?? 0),
            'disputes_lost' => (int)($r['disputes_lost'] ?? 0),
            'median_reply_minutes' => $r['median_reply_minutes'] !== null ? (int)$r['median_reply_minutes'] : null,
            'repeat_buyer_share' => $r['repeat_buyer_share'] !== null ? (float)$r['repeat_buyer_share'] : null,
        ],
        'computed_at' => v1_iso($r['computed_at'] ?? null),
        'methodology' => 'https://equitycoffee.coffee/api/v1/trust-score',
    ]]);
}

function v1_trust_tier(int $score): string {
    if ($score >= 80) return 'A';
    if ($score >= 60) return 'B';
    if ($score >= 40) return 'C';
    return 'D';
}
