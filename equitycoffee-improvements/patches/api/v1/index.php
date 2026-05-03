<?php
/**
 * /api/v1/index.php — Public API v1 router.
 *
 * URL layout (rewritten by /.htaccess):
 *   GET    /api/v1/lots                           → lots.list
 *   GET    /api/v1/lots/{id}                      → lots.get
 *   GET    /api/v1/offers                         → offers.list
 *   GET    /api/v1/offers/{id}                    → offers.get
 *   GET    /api/v1/suppliers                      → suppliers.list
 *   GET    /api/v1/suppliers/{slug}               → suppliers.get
 *   GET    /api/v1/suppliers/{slug}/trust-score   → suppliers.trust
 *   GET    /api/v1/trust-score                    → trust.standard (public/open)
 *   GET    /api/v1/intelligence/index             → intelligence.index
 *   GET    /api/v1/intelligence/origins/{country} → intelligence.origin
 *   POST   /api/v1/copilot/search                 → copilot.search
 *   POST   /api/v1/copilot/match                  → copilot.match
 *   POST   /api/v1/eudr/dossier                   → eudr.create
 *   GET    /api/v1/eudr/dossier/{id}              → eudr.get
 *   GET    /api/v1/webhooks                       → webhooks.list
 *   POST   /api/v1/webhooks                       → webhooks.create
 *   DELETE /api/v1/webhooks/{id}                  → webhooks.delete
 *   GET    /api/v1/openapi.json                   → openapi spec
 *   GET    /api/v1/                               → root: API metadata
 */

declare(strict_types=1);
require_once __DIR__ . '/_lib.php';
v1_handle_options();

$path = $_SERVER['PATH_INFO']
    ?? preg_replace('#^.*/api/v1#', '', strtok($_SERVER['REQUEST_URI'] ?? '/', '?'))
    ?: '/';
$path = '/' . trim($path, '/');
$parts = $path === '/' ? [] : explode('/', trim($path, '/'));

try {

    if ($path === '/' || $path === '') {
        v1_json([
            'ok' => true,
            'name' => 'Equity Coffee API',
            'version' => 'v1',
            'docs' => 'https://equitycoffee.coffee/api-developers.html',
            'openapi' => 'https://equitycoffee.coffee/api/v1/openapi.json',
            'endpoints' => [
                'GET  /lots', 'GET /lots/{id}',
                'GET  /offers', 'GET /offers/{id}',
                'GET  /suppliers', 'GET /suppliers/{slug}', 'GET /suppliers/{slug}/trust-score',
                'GET  /trust-score',
                'GET  /intelligence/index', 'GET /intelligence/origins/{country}',
                'POST /copilot/search', 'POST /copilot/match',
                'POST /eudr/dossier', 'GET /eudr/dossier/{id}',
                'GET/POST/DELETE /webhooks',
            ],
        ]);
    }

    $resource = $parts[0] ?? '';

    switch ($resource) {
        case 'openapi.json':
            require __DIR__ . '/openapi.php'; break;

        case 'lots':
            require __DIR__ . '/lots.php';
            $id = $parts[1] ?? null;
            v1_lots($id); break;

        case 'offers':
            require __DIR__ . '/offers.php';
            $id = $parts[1] ?? null;
            v1_offers($id); break;

        case 'suppliers':
            require __DIR__ . '/suppliers.php';
            $slug = $parts[1] ?? null;
            $sub  = $parts[2] ?? null;
            v1_suppliers($slug, $sub); break;

        case 'trust-score':
            require __DIR__ . '/trust.php';
            v1_trust_standard(); break;

        case 'intelligence':
            require __DIR__ . '/intelligence.php';
            $kind = $parts[1] ?? '';
            $arg  = $parts[2] ?? null;
            v1_intelligence($kind, $arg); break;

        case 'copilot':
            require __DIR__ . '/copilot.php';
            $action = $parts[1] ?? '';
            v1_copilot($action); break;

        case 'eudr':
            require __DIR__ . '/eudr.php';
            $kind = $parts[1] ?? '';
            $id = $parts[2] ?? null;
            v1_eudr($kind, $id); break;

        case 'webhooks':
            require __DIR__ . '/webhooks.php';
            $id = $parts[1] ?? null;
            v1_webhooks($id); break;

        default:
            v1_error('NOT_FOUND', "Unknown resource: $resource", 404);
    }

} catch (PDOException $e) {
    error_log('[apiv1][db] ' . $e->getMessage());
    v1_error('DB_ERROR', 'Database error.', 500);
} catch (Throwable $e) {
    error_log('[apiv1] ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
    v1_error('INTERNAL', 'Unexpected error.', 500);
}
