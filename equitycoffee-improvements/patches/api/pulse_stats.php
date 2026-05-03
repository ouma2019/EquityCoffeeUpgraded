<?php
/**
 * /api/pulse_stats.php — Coffee Pulse public stats (cached in ec_pulse_stats).
 * GET → JSON. Cron `cron/pulse_recompute.php` should refresh hourly.
 * Falls back to live aggregation if cache is empty.
 */
declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=600');
header('Access-Control-Allow-Origin: *');

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

try {
    // Try cache
    $row = $pdo->query("SELECT value_json, computed_at FROM ec_pulse_stats WHERE metric='top'")->fetch();
    if ($row && (time() - strtotime($row['computed_at'])) < 3600) {
        $data = json_decode($row['value_json'], true);
        $data['updated_at'] = date('c', strtotime($row['computed_at']));
        echo json_encode(['ok' => true, 'stats' => $data]); exit;
    }
} catch (Throwable $e) { /* ec_pulse_stats may not exist yet — fall through */ }

// Live recompute (cheap aggregations)
$out = [];
try {
    $out['lots_live'] = (int)$pdo->query("SELECT COUNT(*) FROM ec_lots WHERE status IN ('published','active','live')")->fetchColumn();
    $out['suppliers'] = (int)$pdo->query("SELECT COUNT(*) FROM ec_companies WHERE is_supplier=1 AND COALESCE(public_profile,1)=1")->fetchColumn();
    $out['rfqs_30d']  = (int)$pdo->query("SELECT COUNT(*) FROM ec_marketplace_leads WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
    $kg = $pdo->query("SELECT COALESCE(SUM(qty_kg),0) FROM ec_deals WHERE status IN ('closed','settled','completed') AND YEAR(created_at)=YEAR(CURDATE())")->fetchColumn();
    $out['kg_ytd'] = (int)$kg;

    $stmt = $pdo->query("
      SELECT origin_country AS country, COUNT(*) AS activity
      FROM (
        SELECT origin_country, created_at FROM ec_lots
          WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        UNION ALL
        SELECT origin_country, created_at FROM ec_marketplace_leads
          WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      ) x
      WHERE origin_country IS NOT NULL AND origin_country <> ''
      GROUP BY origin_country
      ORDER BY activity DESC
      LIMIT 12
    ");
    $out['origins'] = array_map(fn($r) => ['country' => $r['country'], 'activity' => (int)$r['activity']], $stmt->fetchAll());

    $stmt = $pdo->query("
      SELECT origin_country AS country, ROUND(AVG(cupping_score),2) AS avg_score
      FROM ec_lots
      WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND cupping_score IS NOT NULL
      GROUP BY origin_country
      ORDER BY avg_score DESC
      LIMIT 12
    ");
    $out['scores'] = array_map(fn($r) => ['country' => $r['country'], 'avg_score' => (float)$r['avg_score']], $stmt->fetchAll());

    $out['updated_at'] = date('c');

    // Persist
    try {
        $pdo->prepare("INSERT INTO ec_pulse_stats (metric, value_json) VALUES ('top', :v)
                       ON DUPLICATE KEY UPDATE value_json=VALUES(value_json), computed_at=NOW()")
            ->execute([':v' => json_encode($out)]);
    } catch (Throwable $e) { /* table may not exist yet */ }

    echo json_encode(['ok' => true, 'stats' => $out]);
} catch (Throwable $e) {
    error_log('[pulse] '.$e->getMessage());
    echo json_encode(['ok' => false, 'message' => 'Stats temporarily unavailable.']);
}
