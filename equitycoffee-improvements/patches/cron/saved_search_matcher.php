<?php
/** /cron/saved_search_matcher.php — match new lots to saved searches and email/push subscribers. */
declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/_mail_queue.php';

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$searches = $pdo->query("
  SELECT s.*, u.email, u.first_name
  FROM ec_saved_searches s
  JOIN ec_users u ON u.id = s.user_id
  WHERE u.status = 'active'
")->fetchAll();

foreach ($searches as $s) {
    $f = json_decode($s['filters_json'], true) ?: [];
    $where = ["status IN ('published','active','live')", "id > :sid"];
    $params = [':sid' => (int)($s['last_match_id'] ?? 0)];
    foreach (['origin_country','process','varietal'] as $col) {
        if (!empty($f[$col])) { $where[] = "$col = :$col"; $params[":$col"] = $f[$col]; }
    }
    if (!empty($f['min_score']))     { $where[] = 'cupping_score >= :ms'; $params[':ms'] = (float)$f['min_score']; }
    if (!empty($f['max_price']))     { $where[] = 'price_per_lb <= :mp';   $params[':mp'] = (float)$f['max_price']; }
    if (!empty($f['eudr_required'])) { $where[] = "eudr_status IN ('compliant','ready')"; }

    $w = implode(' AND ', $where);
    $stmt = $pdo->prepare("SELECT id, slug, title, origin_country, process, cupping_score, price_per_lb, currency
                           FROM ec_lots WHERE $w ORDER BY id ASC LIMIT 25");
    $stmt->execute($params);
    $matches = $stmt->fetchAll();
    if (!$matches) {
        $pdo->prepare("UPDATE ec_saved_searches SET last_run_at=NOW() WHERE id=:id")->execute([':id' => $s['id']]);
        continue;
    }

    $lastId = (int)$matches[count($matches)-1]['id'];
    $base = 'https://equitycoffee.coffee';

    if ($s['notify_email']) {
        $list = '';
        foreach ($matches as $m) {
            $url = "$base/lot/" . ($m['slug'] ?: 'lot') . '-' . $m['id'];
            $price = $m['price_per_lb'] ? '$' . number_format((float)$m['price_per_lb'], 2) . '/lb' : 'Price on request';
            $list .= "<li><a href=\"$url\">" . htmlspecialchars($m['title']) . "</a> — "
                  . htmlspecialchars($m['origin_country'] ?? '') . " · "
                  . htmlspecialchars($m['process'] ?? '') . " · " . $price . "</li>";
        }
        $html = "<p>Hi " . htmlspecialchars($s['first_name'] ?: 'there') . ",</p>"
              . "<p>Your saved search <b>" . htmlspecialchars($s['label']) . "</b> matched " . count($matches) . " new lots:</p>"
              . "<ul>$list</ul>"
              . "<p><a href=\"$base/marketplace.html\">Open the marketplace</a> · "
              . "<a href=\"$base/saved-searches.html\">Manage saved searches</a></p>";
        ec_mail_enqueue($s['email'], "New matches for " . $s['label'], $html, 'saved_search_match');
    }
    // Push optional — push send is in cron/push_send.php
    $pdo->prepare("UPDATE ec_saved_searches SET last_match_id=:lm, last_run_at=NOW() WHERE id=:id")
        ->execute([':lm' => $lastId, ':id' => $s['id']]);
}
echo "ok\n";
