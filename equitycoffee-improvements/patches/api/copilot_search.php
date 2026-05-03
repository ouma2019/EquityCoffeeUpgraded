<?php
/**
 * /api/copilot_search.php — keyword-fallback search used when no LLM key is configured.
 *
 *   POST { "query": "Ethiopian washed 84+" }
 *
 * This endpoint is FREE — pure SQL — and is what the home-page widget falls back to
 * when OPENAI_API_KEY is not present. Same response shape as the LLM-powered endpoint
 * so the widget code is identical.
 */

declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/_security.php';

security_init();
require_same_origin();
csrf_require();
rate_limit('copilot-fallback', 30, 60);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'POST only']); exit;
}

$body = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
$q = trim((string)($body['query'] ?? ''));
if (mb_strlen($q) < 2) {
    http_response_code(422); header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'query too short']); exit;
}

// Heuristic filter extraction (no AI required) ------------------------------
$filters = [];
$ql = mb_strtolower($q);

// origin (small list — extend freely)
$origins = ['ethiopia','colombia','brazil','kenya','rwanda','burundi','honduras','guatemala',
            'costa rica','peru','mexico','indonesia','vietnam','el salvador','nicaragua','uganda','tanzania','panama','yemen'];
foreach ($origins as $o) if (str_contains($ql, $o)) { $filters['origin'] = ucwords($o); break; }

// process
foreach (['washed','natural','honey','anaerobic','experimental'] as $p)
    if (str_contains($ql, $p)) { $filters['process'] = $p; break; }

// score
if (preg_match('/(\d{2})\s*\+/', $ql, $m)) $filters['min_score'] = (float)$m[1];

// price ceiling
if (preg_match('/(?:under|below|max|<)\s*\$?\s*(\d+(?:\.\d+)?)/i', $ql, $m)) $filters['max_price_per_lb'] = (float)$m[1];

// EUDR / sample
if (str_contains($ql, 'eudr')) $filters['eudr_required'] = true;
if (str_contains($ql, 'sample')) $filters['sample_required'] = true;

// Build SQL --------------------------------------------------------------------
$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$where = ["status IN ('published','active','live')"];
$params = [];
if (!empty($filters['origin']))  { $where[] = 'origin_country = :o'; $params[':o'] = $filters['origin']; }
if (!empty($filters['process'])) { $where[] = 'process = :p';        $params[':p'] = $filters['process']; }
if (!empty($filters['min_score'])) { $where[] = 'cupping_score >= :ms'; $params[':ms'] = $filters['min_score']; }
if (!empty($filters['max_price_per_lb'])) { $where[] = 'price_per_lb <= :mp'; $params[':mp'] = $filters['max_price_per_lb']; }
if (!empty($filters['eudr_required'])) $where[] = "eudr_status IN ('compliant','ready')";
if (!empty($filters['sample_required'])) $where[] = "sample_available = 1";

// Free-text fulltext fallback if no concrete filter extracted
if (!array_filter($filters)) {
    $where[] = 'MATCH(title, description, varietal, process) AGAINST (:ft IN NATURAL LANGUAGE MODE)';
    $params[':ft'] = $q;
}
$w = implode(' AND ', $where);
$stmt = $pdo->prepare("SELECT id, slug, title, origin_country, process, cupping_score,
                              price_per_lb, currency, eudr_status, sample_available, supplier_id
                       FROM ec_lots WHERE $w ORDER BY cupping_score DESC, created_at DESC LIMIT 10");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$base = 'https://equitycoffee.coffee';
$matches = array_map(function ($r) use ($base, $filters) {
    // Simple "fit score" without AI — boost on score, exact origin, low price
    $fit = 60;
    if (!empty($filters['min_score']) && $r['cupping_score'] >= $filters['min_score']) $fit += 12;
    if (!empty($filters['origin']) && strcasecmp($r['origin_country'], $filters['origin']) === 0) $fit += 12;
    if (!empty($filters['max_price_per_lb']) && $r['price_per_lb'] <= $filters['max_price_per_lb']) $fit += 8;
    if (!empty($filters['process']) && $r['process'] === $filters['process']) $fit += 8;
    return [
        'lot_id' => (int)$r['id'],
        'title' => $r['title'],
        'url' => "$base/lot/" . ($r['slug'] ?: 'lot') . '-' . $r['id'],
        'fit_score' => min(100, $fit),
        'reasoning' => trim(implode('; ', array_filter([
            !empty($filters['origin']) ? 'origin match' : null,
            !empty($filters['process']) ? 'process match' : null,
            !empty($filters['min_score']) ? "score {$r['cupping_score']} ≥ {$filters['min_score']}" : null,
            !empty($filters['max_price_per_lb']) ? 'within price cap' : null,
        ]))) ?: 'matches your search keywords',
        'origin' => $r['origin_country'],
        'process' => $r['process'],
        'cupping_score' => $r['cupping_score'] !== null ? (float)$r['cupping_score'] : null,
        'price' => ['amount' => $r['price_per_lb'] !== null ? (float)$r['price_per_lb'] : null,
                    'currency' => $r['currency'] ?: 'USD', 'unit' => 'lb'],
        'eudr_status' => $r['eudr_status'],
        'sample_available' => (bool)$r['sample_available'],
    ];
}, $rows);

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => true,
    'query' => $q,
    'filters' => $filters,
    'matches' => $matches,
    'meta' => ['model' => 'keyword-fallback', 'returned' => count($matches)],
]);
