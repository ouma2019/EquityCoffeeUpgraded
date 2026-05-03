<?php
/**
 * /api/v1/intelligence.php — Coffee Intelligence (price index, demand heatmap, origin spotlight).
 *
 * Read-only public for the index summary; full breakdown / origin detail requires
 * read:intelligence scope (Pro tier and above).
 */

declare(strict_types=1);

function v1_intelligence(string $kind, ?string $arg): void {
    v1_method_in(['GET']);

    if ($kind === 'index') {
        // Public summary, deeper detail behind auth.
        $authed = false;
        try { v1_require_key(['read:intelligence']); $authed = true; } catch (Throwable $e) {
            rate_limit('apiv1pub:intel', 30, 60);
        }
        v1_intel_index($authed); return;
    }

    if ($kind === 'origins' && $arg) {
        v1_require_key(['read:intelligence']);
        v1_intel_origin($arg); return;
    }

    if ($kind === 'demand') {
        v1_require_key(['read:intelligence']);
        v1_intel_demand(); return;
    }

    v1_error('NOT_FOUND', "Unknown intelligence sub-resource: $kind", 404);
}

function v1_intel_index(bool $authed): void {
    // Aggregate latest price per (country,process) over the past 30 days.
    $sql = "
      SELECT
        l.origin_country AS country,
        COALESCE(l.process,'unknown') AS process,
        COUNT(*) AS lots,
        ROUND(AVG(l.price_per_lb), 4) AS avg_price_per_lb,
        ROUND(MIN(l.price_per_lb), 4) AS min_price_per_lb,
        ROUND(MAX(l.price_per_lb), 4) AS max_price_per_lb,
        ROUND(AVG(l.cupping_score), 2) AS avg_score
      FROM ec_lots l
      WHERE l.status IN ('published','active','live')
        AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        AND l.price_per_lb IS NOT NULL
      GROUP BY l.origin_country, COALESCE(l.process,'unknown')
      ORDER BY country, avg_price_per_lb DESC
    ";
    $rows = v1_pdo()->query($sql)->fetchAll();

    $byCountry = [];
    foreach ($rows as $r) {
        $byCountry[$r['country']]['country'] = $r['country'];
        $byCountry[$r['country']]['lots'] = ($byCountry[$r['country']]['lots'] ?? 0) + (int)$r['lots'];
        $byCountry[$r['country']]['processes'][] = [
            'process' => $r['process'],
            'lots' => (int)$r['lots'],
            'avg_price_per_lb' => $authed ? (float)$r['avg_price_per_lb'] : null,
            'min_price_per_lb' => $authed ? (float)$r['min_price_per_lb'] : null,
            'max_price_per_lb' => $authed ? (float)$r['max_price_per_lb'] : null,
            'avg_score' => $r['avg_score'] !== null ? (float)$r['avg_score'] : null,
        ];
    }

    v1_json([
        'ok' => true,
        'window' => '30d',
        'as_of' => date('c'),
        'data' => array_values($byCountry),
        'auth_required_for_prices' => !$authed,
    ]);
}

function v1_intel_origin(string $country): void {
    $sql = "
      SELECT
        DATE(created_at) AS day,
        COUNT(*) AS lots,
        ROUND(AVG(price_per_lb),4) AS avg_price_per_lb,
        ROUND(AVG(cupping_score),2) AS avg_score
      FROM ec_lots
      WHERE origin_country = :c
        AND status IN ('published','active','live')
        AND created_at >= DATE_SUB(NOW(), INTERVAL 180 DAY)
      GROUP BY DATE(created_at)
      ORDER BY day
    ";
    $stmt = v1_pdo()->prepare($sql);
    $stmt->execute([':c' => $country]);
    $series = $stmt->fetchAll();

    v1_json([
        'ok' => true,
        'country' => $country,
        'window' => '180d',
        'series' => array_map(fn($r) => [
            'day' => $r['day'],
            'lots' => (int)$r['lots'],
            'avg_price_per_lb' => (float)$r['avg_price_per_lb'],
            'avg_score' => $r['avg_score'] !== null ? (float)$r['avg_score'] : null,
        ], $series),
    ]);
}

function v1_intel_demand(): void {
    $sql = "
      SELECT origin_country AS country, COUNT(*) AS rfqs
      FROM ec_marketplace_leads
      WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      GROUP BY origin_country
      ORDER BY rfqs DESC
      LIMIT 50
    ";
    $rows = v1_pdo()->query($sql)->fetchAll();
    v1_json([
        'ok' => true,
        'window' => '30d',
        'data' => array_map(fn($r) => ['country' => $r['country'], 'rfqs' => (int)$r['rfqs']], $rows),
    ]);
}
