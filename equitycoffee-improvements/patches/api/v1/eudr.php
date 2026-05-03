<?php
/**
 * /api/v1/eudr.php — EUDR-as-a-Service (productized dossier flow).
 *
 *  POST /api/v1/eudr/dossier   { lot_id?, geolocations:[{lat,lng,plot_id?}], producer:{name,country,...},
 *                                supply_chain:[{step, party, country}], commodity:{kind:"coffee", form:"green", quantity_kg} }
 *      → creates an EUDR DDS dossier, returns id + status + checklist of missing items.
 *
 *  GET  /api/v1/eudr/dossier/{id}
 *      → returns dossier with current state, links to documents, EUDR-ready PDF when complete.
 *
 *  Pricing notes (server-enforced, configurable):
 *    free        → 1 dossier / 30 days
 *    pro         → unlimited
 *    enterprise  → unlimited + custom fields
 *  These are derived from the API-key plan field.
 */

declare(strict_types=1);

function v1_eudr(string $kind, ?string $id): void {
    $key = v1_require_key(['eudr:write']);
    if ($kind === 'dossier' && $id === null) {
        v1_method_in(['POST']);
        v1_eudr_create($key); return;
    }
    if ($kind === 'dossier' && $id !== null) {
        v1_method_in(['GET']);
        v1_eudr_get($key, (int)$id); return;
    }
    v1_error('NOT_FOUND', "Unknown eudr resource: $kind", 404);
}

function v1_eudr_create(array $key): void {
    $b = v1_body();

    // Plan limit
    if (($key['plan'] ?? 'free') === 'free') {
        $stmt = v1_pdo()->prepare("SELECT COUNT(*) FROM ec_eudr_dossiers
            WHERE company_id = :c AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $stmt->execute([':c' => $key['company_id']]);
        if ((int)$stmt->fetchColumn() >= 1) {
            v1_error('PLAN_LIMIT', 'Free plan allows 1 dossier per 30 days. Upgrade for unlimited.', 402);
        }
    }

    // Validate
    $required = ['producer','commodity','geolocations','supply_chain'];
    foreach ($required as $f) {
        if (empty($b[$f])) v1_error('VALIDATION', "Missing field: $f", 422);
    }
    if (!is_array($b['geolocations']) || count($b['geolocations']) < 1) {
        v1_error('VALIDATION', 'At least one geolocation point required.', 422);
    }

    $idempotent = $_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? null;
    if ($idempotent && !idempotent('eudr_dossier_create', $idempotent)) {
        v1_error('CONFLICT', 'Duplicate request blocked by idempotency key.', 409);
    }

    $payload = [
        ':c' => $key['company_id'],
        ':api_key_id' => $key['id'],
        ':lot_id' => isset($b['lot_id']) ? (int)$b['lot_id'] : null,
        ':producer'      => json_encode($b['producer']),
        ':commodity'     => json_encode($b['commodity']),
        ':geolocations'  => json_encode($b['geolocations']),
        ':supply_chain'  => json_encode($b['supply_chain']),
        ':status' => 'draft',
    ];
    $stmt = v1_pdo()->prepare("
        INSERT INTO ec_eudr_dossiers
            (company_id, api_key_id, lot_id, producer, commodity, geolocations, supply_chain, status, created_at)
        VALUES (:c, :api_key_id, :lot_id, :producer, :commodity, :geolocations, :supply_chain, :status, NOW())
    ");
    $stmt->execute($payload);
    $newId = (int)v1_pdo()->lastInsertId();

    // Compute completeness checklist
    $missing = v1_eudr_missing($b);

    // Fire webhook
    require_once __DIR__ . '/../_webhook_dispatch.php';
    ec_webhook_fire('eudr.dossier.created', [
        'dossier_id' => $newId, 'lot_id' => $payload[':lot_id'], 'company_id' => $key['company_id'],
        'missing' => $missing,
    ]);

    v1_json([
        'ok' => true,
        'dossier' => [
            'id' => $newId,
            'status' => empty($missing) ? 'ready_for_signature' : 'draft',
            'missing' => $missing,
            'pdf_url' => null,
            'public_proof_url' => null,
        ],
    ], 201);
}

function v1_eudr_get(array $key, int $id): void {
    $stmt = v1_pdo()->prepare("SELECT * FROM ec_eudr_dossiers WHERE id=:id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $r = $stmt->fetch();
    if (!$r) v1_error('NOT_FOUND', 'Dossier not found.', 404);
    if ((int)$r['company_id'] !== (int)$key['company_id'] && !in_array('admin', explode(',', (string)$key['scopes']))) {
        v1_error('FORBIDDEN', 'Not your dossier.', 403);
    }

    $base = 'https://equitycoffee.coffee';
    v1_json([
        'ok' => true,
        'dossier' => [
            'id' => (int)$r['id'],
            'status' => $r['status'],
            'lot_id' => $r['lot_id'] ? (int)$r['lot_id'] : null,
            'producer' => json_decode($r['producer'], true),
            'commodity' => json_decode($r['commodity'], true),
            'geolocations' => json_decode($r['geolocations'], true),
            'supply_chain' => json_decode($r['supply_chain'], true),
            'pdf_url' => $r['pdf_path'] ? "$base/{$r['pdf_path']}" : null,
            'public_proof_url' => $r['public_token']
                ? "$base/eudr-public.html?token=" . urlencode($r['public_token'])
                : null,
            'created_at' => v1_iso($r['created_at']),
            'updated_at' => v1_iso($r['updated_at']),
        ],
    ]);
}

function v1_eudr_missing(array $b): array {
    $missing = [];
    foreach (['name','country'] as $f) {
        if (empty($b['producer'][$f])) $missing[] = "producer.$f";
    }
    foreach (['kind','form','quantity_kg'] as $f) {
        if (empty($b['commodity'][$f])) $missing[] = "commodity.$f";
    }
    if (empty($b['geolocations'])) $missing[] = 'geolocations';
    if (empty($b['supply_chain']))  $missing[] = 'supply_chain';
    return $missing;
}
