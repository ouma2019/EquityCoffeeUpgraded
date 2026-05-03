<?php
/** /cron/pulse_recompute.php — refresh the public Coffee Pulse cache. Run hourly. */
declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';
$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$out = [];
$out['lots_live'] = (int)$pdo->query("SELECT COUNT(*) FROM ec_lots WHERE status IN ('published','active','live')")->fetchColumn();
$out['suppliers'] = (int)$pdo->query("SELECT COUNT(*) FROM ec_companies WHERE is_supplier=1 AND COALESCE(public_profile,1)=1")->fetchColumn();
$out['rfqs_30d']  = (int)$pdo->query("SELECT COUNT(*) FROM ec_marketplace_leads WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
$out['kg_ytd']    = (int)$pdo->query("SELECT COALESCE(SUM(qty_kg),0) FROM ec_deals WHERE status IN ('closed','settled','completed') AND YEAR(created_at)=YEAR(CURDATE())")->fetchColumn();

$stmt = $pdo->query("
  SELECT origin_country AS country, COUNT(*) AS activity FROM (
    SELECT origin_country, created_at FROM ec_lots WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    UNION ALL
    SELECT origin_country, created_at FROM ec_marketplace_leads WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
  ) x WHERE origin_country IS NOT NULL AND origin_country <> ''
  GROUP BY origin_country ORDER BY activity DESC LIMIT 12");
$out['origins'] = array_map(fn($r) => ['country' => $r['country'], 'activity' => (int)$r['activity']], $stmt->fetchAll());

$stmt = $pdo->query("
  SELECT origin_country AS country, ROUND(AVG(cupping_score),2) AS avg_score
  FROM ec_lots
  WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND cupping_score IS NOT NULL
  GROUP BY origin_country ORDER BY avg_score DESC LIMIT 12");
$out['scores'] = array_map(fn($r) => ['country' => $r['country'], 'avg_score' => (float)$r['avg_score']], $stmt->fetchAll());

$out['updated_at'] = date('c');
$pdo->prepare("INSERT INTO ec_pulse_stats (metric, value_json) VALUES ('top', :v)
               ON DUPLICATE KEY UPDATE value_json=VALUES(value_json), computed_at=NOW()")
    ->execute([':v' => json_encode($out)]);
echo "ok\n";
