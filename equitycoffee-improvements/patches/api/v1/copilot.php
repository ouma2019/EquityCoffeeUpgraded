<?php
/**
 * /api/v1/copilot.php — AI Deal Copilot (sourcing + matching) using OpenAI gpt-5.2.
 *
 * Endpoints:
 *   POST /api/v1/copilot/search   { "query": "find me 84+ washed Ethiopian SHB <$5/lb available before March" }
 *     → 1) Asks gpt-5.2 to extract structured filters from natural language
 *     → 2) Runs a SQL search on ec_lots with those filters
 *     → 3) Asks gpt-5.2 to rank top 10 with one-line reasoning per match
 *   POST /api/v1/copilot/match    { "lot_id": 42 } → finds matching buyer RFQs and suggests outreach copy.
 *
 * REQUIRES OpenAI API key in the environment as OPENAI_API_KEY (or define('OPENAI_API_KEY','sk-...')
 * inside the secrets file outside web root).
 */

declare(strict_types=1);

function v1_copilot(string $action): void {
    v1_method_in(['POST']);
    $key = v1_require_key(['copilot:search']);

    if ($action === 'search') { v1_copilot_search($key); return; }
    if ($action === 'match')  { v1_copilot_match($key); return; }
    v1_error('NOT_FOUND', "Unknown copilot action: $action", 404);
}

function v1_copilot_openai_key(): string {
    $k = defined('OPENAI_API_KEY') ? OPENAI_API_KEY : (getenv('OPENAI_API_KEY') ?: '');
    if (!$k) {
        // Graceful degradation: no LLM key configured.
        // Return a structured fallback that the widget renders nicely.
        v1_json([
            'ok' => true,
            'query' => v1_body()['query'] ?? '',
            'filters' => [],
            'matches' => [],
            'message' => 'AI Copilot is not enabled on this deployment yet. The platform will fall back to keyword search — set OPENAI_API_KEY in your secrets file to enable natural-language search.',
            'meta' => ['model' => 'disabled'],
        ]);
    }
    return $k;
}

function v1_copilot_chat(array $messages, ?string $jsonSchema = null): array {
    $url = 'https://api.openai.com/v1/chat/completions';
    $payload = [
        'model' => defined('OPENAI_COPILOT_MODEL') ? OPENAI_COPILOT_MODEL : 'gpt-5.2',
        'messages' => $messages,
        'temperature' => 0.2,
    ];
    if ($jsonSchema) {
        $payload['response_format'] = ['type' => 'json_schema', 'json_schema' => $jsonSchema];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . v1_copilot_openai_key(),
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 30,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false) v1_error('UPSTREAM', 'OpenAI request failed: ' . curl_error($ch), 502);
    curl_close($ch);
    if ($code >= 400) v1_error('UPSTREAM', "OpenAI returned $code", 502, ['raw' => $body]);

    $j = json_decode($body, true);
    $content = $j['choices'][0]['message']['content'] ?? '';
    if ($jsonSchema) {
        $parsed = json_decode($content, true);
        if (!is_array($parsed)) v1_error('UPSTREAM', 'OpenAI returned non-JSON.', 502);
        return $parsed;
    }
    return ['text' => $content, 'raw' => $j];
}

function v1_copilot_search(array $apiKey): void {
    $body = v1_body();
    $q = trim((string)($body['query'] ?? ''));
    if (mb_strlen($q) < 4 || mb_strlen($q) > 600) {
        v1_error('VALIDATION', 'query must be 4–600 characters.', 422);
    }

    // 1) Extract structured filters from natural language
    $extract = v1_copilot_chat(
        [
            ['role' => 'system', 'content' => 'You convert natural-language coffee sourcing requests into JSON filters. Use ISO country names. Process is one of: washed, natural, honey, anaerobic, experimental. Score is the SCA cupping score 80–95. Currency is ISO 4217. Output ONLY the JSON.'],
            ['role' => 'user', 'content' => $q],
        ],
        [
            'name' => 'coffee_filters',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'origin' => ['type' => ['string', 'null']],
                    'process' => ['type' => ['string', 'null']],
                    'varietal' => ['type' => ['string', 'null']],
                    'min_score' => ['type' => ['number', 'null']],
                    'max_price_per_lb' => ['type' => ['number', 'null']],
                    'currency' => ['type' => ['string', 'null']],
                    'min_qty_kg' => ['type' => ['number', 'null']],
                    'available_before' => ['type' => ['string', 'null'], 'description' => 'ISO date'],
                    'eudr_required' => ['type' => 'boolean'],
                    'sample_required' => ['type' => 'boolean'],
                ],
                'required' => ['eudr_required', 'sample_required'],
                'additionalProperties' => false,
            ],
            'strict' => true,
        ]
    );

    // 2) Run the SQL search
    $where = ["status IN ('published','active','live')"];
    $params = [];
    if ($extract['origin'])   { $where[] = 'origin_country = :origin'; $params[':origin'] = $extract['origin']; }
    if ($extract['process'])  { $where[] = 'process = :process'; $params[':process'] = $extract['process']; }
    if ($extract['varietal']) { $where[] = 'varietal LIKE :var'; $params[':var'] = '%' . $extract['varietal'] . '%'; }
    if ($extract['min_score']) { $where[] = 'cupping_score >= :ms'; $params[':ms'] = (float)$extract['min_score']; }
    if ($extract['max_price_per_lb']) { $where[] = 'price_per_lb <= :mp'; $params[':mp'] = (float)$extract['max_price_per_lb']; }
    if (!empty($extract['eudr_required'])) { $where[] = "eudr_status IN ('compliant','ready')"; }
    if (!empty($extract['sample_required'])) { $where[] = 'sample_available = 1'; }

    $w = implode(' AND ', $where);
    $sql = "SELECT id, slug, title, origin_country, varietal, process, cupping_score,
                   available_qty, qty_unit, price_per_lb, currency, supplier_id,
                   eudr_status, sample_available
            FROM ec_lots WHERE $w ORDER BY cupping_score DESC, created_at DESC LIMIT 30";
    $stmt = v1_pdo()->prepare($sql);
    $stmt->execute($params);
    $candidates = $stmt->fetchAll();

    if (!$candidates) {
        v1_json([
            'ok' => true,
            'query' => $q,
            'filters' => $extract,
            'matches' => [],
            'message' => 'No matching lots found. Adjust filters or set up a saved search to get notified.',
        ]);
    }

    // 3) Ask gpt-5.2 to rank top 10 with reasoning
    $brief = array_map(fn($r) => [
        'id' => (int)$r['id'],
        'title' => $r['title'],
        'origin' => $r['origin_country'],
        'process' => $r['process'],
        'varietal' => $r['varietal'],
        'score' => $r['cupping_score'] !== null ? (float)$r['cupping_score'] : null,
        'price_per_lb' => $r['price_per_lb'] !== null ? (float)$r['price_per_lb'] : null,
        'currency' => $r['currency'],
        'qty' => (float)$r['available_qty'],
        'eudr' => $r['eudr_status'],
        'sample' => (bool)$r['sample_available'],
    ], $candidates);

    $rank = v1_copilot_chat(
        [
            ['role' => 'system', 'content' => 'You are a senior coffee sourcing analyst at Equity Coffee. Rank lots for the user query. Be concise. Return JSON.'],
            ['role' => 'user', 'content' => "Query:\n$q\n\nCandidates JSON:\n" . json_encode($brief)],
        ],
        [
            'name' => 'ranking',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'matches' => [
                        'type' => 'array', 'maxItems' => 10,
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'lot_id' => ['type' => 'integer'],
                                'fit_score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                                'reasoning' => ['type' => 'string', 'maxLength' => 240],
                            ],
                            'required' => ['lot_id','fit_score','reasoning'],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'required' => ['matches'],
                'additionalProperties' => false,
            ],
            'strict' => true,
        ]
    );

    // Hydrate URLs
    $byId = [];
    foreach ($candidates as $c) $byId[(int)$c['id']] = $c;
    $base = 'https://equitycoffee.coffee';
    $matches = [];
    foreach ($rank['matches'] as $m) {
        $c = $byId[(int)$m['lot_id']] ?? null;
        if (!$c) continue;
        $matches[] = [
            'lot_id' => (int)$c['id'],
            'title' => $c['title'],
            'url' => "$base/lot/" . ($c['slug'] ?: 'lot') . '-' . $c['id'],
            'fit_score' => (int)$m['fit_score'],
            'reasoning' => $m['reasoning'],
            'origin' => $c['origin_country'],
            'process' => $c['process'],
            'cupping_score' => $c['cupping_score'] !== null ? (float)$c['cupping_score'] : null,
            'price' => ['amount' => $c['price_per_lb'] !== null ? (float)$c['price_per_lb'] : null,
                        'currency' => $c['currency'] ?: 'USD', 'unit' => 'lb'],
            'eudr_status' => $c['eudr_status'],
            'sample_available' => (bool)$c['sample_available'],
        ];
    }

    // Log usage
    try {
        v1_pdo()->prepare("INSERT INTO ec_copilot_queries (api_key_id, company_id, query, filters, matches_count, created_at)
                          VALUES (:k, :c, :q, :f, :n, NOW())")
            ->execute([
                ':k' => $apiKey['id'],
                ':c' => $apiKey['company_id'],
                ':q' => $q,
                ':f' => json_encode($extract),
                ':n' => count($matches),
            ]);
    } catch (Throwable $e) {}

    v1_json([
        'ok' => true,
        'query' => $q,
        'filters' => $extract,
        'matches' => $matches,
        'meta' => ['model' => defined('OPENAI_COPILOT_MODEL') ? OPENAI_COPILOT_MODEL : 'gpt-5.2', 'returned' => count($matches)],
    ]);
}

function v1_copilot_match(array $apiKey): void {
    $body = v1_body();
    $lotId = (int)($body['lot_id'] ?? 0);
    if ($lotId <= 0) v1_error('VALIDATION', 'lot_id required.', 422);

    // Pull lot
    $stmt = v1_pdo()->prepare("SELECT * FROM ec_lots WHERE id=:id LIMIT 1");
    $stmt->execute([':id' => $lotId]);
    $lot = $stmt->fetch();
    if (!$lot) v1_error('NOT_FOUND', 'Lot not found.', 404);

    // Find recent open RFQs that mention origin/process/score
    $sql = "SELECT id, buyer_id, title, description, origin_country, target_score, max_price_per_lb, qty_kg, created_at
            FROM ec_marketplace_leads
            WHERE status IN ('open','active')
              AND (origin_country = :oc OR origin_country IS NULL OR origin_country = '')
              AND (target_score IS NULL OR target_score <= :sc)
              AND created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
            ORDER BY created_at DESC LIMIT 30";
    $stmt = v1_pdo()->prepare($sql);
    $stmt->execute([':oc' => $lot['origin_country'], ':sc' => (float)($lot['cupping_score'] ?? 80)]);
    $leads = $stmt->fetchAll();

    if (!$leads) {
        v1_json(['ok' => true, 'lot_id' => $lotId, 'matches' => [], 'message' => 'No open RFQs match this lot in the last 60 days.']);
    }

    $rank = v1_copilot_chat([
        ['role' => 'system', 'content' => 'You match a coffee lot to buyer RFQs. Output JSON. For each match include a 1-line reason and a 1-paragraph outreach message the supplier could send.'],
        ['role' => 'user', 'content' =>
            "LOT:\n" . json_encode([
                'id' => (int)$lot['id'],
                'title' => $lot['title'],
                'origin' => $lot['origin_country'],
                'process' => $lot['process'],
                'varietal' => $lot['varietal'],
                'score' => $lot['cupping_score'] !== null ? (float)$lot['cupping_score'] : null,
                'price_per_lb' => $lot['price_per_lb'] !== null ? (float)$lot['price_per_lb'] : null,
                'qty' => (float)$lot['available_qty'],
                'eudr' => $lot['eudr_status'],
            ]) .
            "\n\nRFQs:\n" . json_encode($leads)
        ],
    ], [
        'name' => 'lot_to_rfq',
        'schema' => [
            'type' => 'object',
            'properties' => [
                'matches' => [
                    'type' => 'array', 'maxItems' => 10,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'rfq_id' => ['type' => 'integer'],
                            'fit_score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                            'reasoning' => ['type' => 'string', 'maxLength' => 240],
                            'outreach_message' => ['type' => 'string', 'maxLength' => 1200],
                        ],
                        'required' => ['rfq_id','fit_score','reasoning','outreach_message'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['matches'],
            'additionalProperties' => false,
        ],
        'strict' => true,
    ]);

    v1_json(['ok' => true, 'lot_id' => $lotId, 'matches' => $rank['matches']]);
}
