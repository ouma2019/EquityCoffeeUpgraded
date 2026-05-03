<?php
/**
 * /api/v1/openapi.php — emits OpenAPI 3.1 spec for the public API.
 * Served at /api/v1/openapi.json.
 */
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'openapi' => '3.1.0',
    'info' => [
        'title' => 'Equity Coffee API',
        'version' => '1.0.0',
        'description' => "Public API for Equity Coffee — discover verified specialty coffee lots, offers, suppliers, trust scores, and intelligence. Use Authorization: Bearer ec_live_… on every authenticated request.",
        'contact' => ['name' => 'Equity Coffee Developers', 'url' => 'https://equitycoffee.coffee/api-developers.html'],
        'license' => ['name' => 'Equity Coffee API Terms', 'url' => 'https://equitycoffee.coffee/terms.html'],
    ],
    'servers' => [['url' => 'https://equitycoffee.coffee/api/v1']],
    'security' => [['apiKey' => []]],
    'components' => [
        'securitySchemes' => [
            'apiKey' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'EC-API-Key'],
        ],
        'schemas' => [
            'Pagination' => [
                'type' => 'object',
                'properties' => [
                    'total' => ['type' => 'integer'], 'page' => ['type' => 'integer'],
                    'per_page' => ['type' => 'integer'], 'total_pages' => ['type' => 'integer'],
                ],
            ],
            'Lot' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'], 'slug' => ['type' => 'string'],
                    'title' => ['type' => 'string'], 'url' => ['type' => 'string', 'format' => 'uri'],
                    'origin' => [
                        'type' => 'object',
                        'properties' => [
                            'country' => ['type' => 'string'], 'region' => ['type' => 'string', 'nullable' => true],
                        ],
                    ],
                    'varietal' => ['type' => 'string', 'nullable' => true],
                    'process' => ['type' => 'string', 'nullable' => true],
                    'cupping_score' => ['type' => 'number', 'nullable' => true],
                    'available' => ['type' => 'object'],
                    'price' => ['type' => 'object'],
                    'eudr_status' => ['type' => 'string', 'nullable' => true],
                ],
            ],
            'Error' => [
                'type' => 'object',
                'properties' => [
                    'ok' => ['type' => 'boolean'],
                    'error' => [
                        'type' => 'object',
                        'properties' => [
                            'code' => ['type' => 'string'],
                            'message' => ['type' => 'string'],
                            'request_id' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'paths' => [
        '/lots' => [
            'get' => [
                'summary' => 'List lots',
                'parameters' => [
                    ['name' => 'origin',    'in' => 'query', 'schema' => ['type' => 'string']],
                    ['name' => 'process',   'in' => 'query', 'schema' => ['type' => 'string']],
                    ['name' => 'min_score', 'in' => 'query', 'schema' => ['type' => 'number']],
                    ['name' => 'available', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                    ['name' => 'eudr',      'in' => 'query', 'schema' => ['type' => 'string']],
                    ['name' => 'q',         'in' => 'query', 'schema' => ['type' => 'string']],
                    ['name' => 'page',      'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 1]],
                    ['name' => 'per_page',  'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 25, 'maximum' => 100]],
                ],
                'responses' => ['200' => ['description' => 'OK']],
            ],
        ],
        '/lots/{id}'        => ['get' => ['summary' => 'Get lot', 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'OK']]]],
        '/offers'           => ['get' => ['summary' => 'List offers', 'responses' => ['200' => ['description' => 'OK']]]],
        '/offers/{id}'      => ['get' => ['summary' => 'Get offer',  'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'OK']]]],
        '/suppliers'        => ['get' => ['summary' => 'List suppliers', 'responses' => ['200' => ['description' => 'OK']]]],
        '/suppliers/{slug}' => ['get' => ['summary' => 'Get supplier', 'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'responses' => ['200' => ['description' => 'OK']]]],
        '/suppliers/{slug}/trust-score' => ['get' => ['summary' => 'Get supplier trust-score detail', 'parameters' => [['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'responses' => ['200' => ['description' => 'OK']]]],
        '/trust-score'      => ['get' => ['summary' => 'Open Trust Standard methodology', 'responses' => ['200' => ['description' => 'OK']]]],
        '/intelligence/index' => ['get' => ['summary' => '30-day origin price index', 'responses' => ['200' => ['description' => 'OK']]]],
        '/intelligence/origins/{country}' => ['get' => ['summary' => '180-day origin time series', 'parameters' => [['name' => 'country', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'responses' => ['200' => ['description' => 'OK']]]],
        '/copilot/search'   => ['post' => ['summary' => 'AI Deal Copilot — natural-language search', 'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string']]]]]], 'responses' => ['200' => ['description' => 'OK']]]],
        '/copilot/match'    => ['post' => ['summary' => 'Match a lot to open buyer RFQs', 'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['lot_id' => ['type' => 'integer']]]]]], 'responses' => ['200' => ['description' => 'OK']]]],
        '/eudr/dossier'     => ['post' => ['summary' => 'Create EUDR dossier', 'responses' => ['201' => ['description' => 'Created']]]],
        '/eudr/dossier/{id}' => ['get' => ['summary' => 'Get EUDR dossier', 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'OK']]]],
        '/webhooks'         => [
            'get'  => ['summary' => 'List webhooks', 'responses' => ['200' => ['description' => 'OK']]],
            'post' => ['summary' => 'Create webhook', 'responses' => ['201' => ['description' => 'Created']]],
        ],
        '/webhooks/{id}'    => ['delete' => ['summary' => 'Revoke webhook', 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'OK']]]],
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
exit;
