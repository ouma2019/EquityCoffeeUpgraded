<?php
/** /api/v1/trust.php — public Open Trust Standard methodology endpoint. */
declare(strict_types=1);

function v1_trust_standard(): void {
    v1_method_in(['GET']);
    rate_limit('apiv1pub:trust', 60, 60);

    v1_json([
        'ok' => true,
        'standard' => 'Equity Coffee Open Trust Score (ECOTS)',
        'version' => '1.0',
        'license' => 'CC BY 4.0',
        'methodology_url' => 'https://equitycoffee.coffee/coffee-pulse.html#trust',
        'scale' => ['min' => 0, 'max' => 100],
        'tiers' => [
            ['letter' => 'A', 'min' => 80, 'label' => 'Industry-leading'],
            ['letter' => 'B', 'min' => 60, 'label' => 'Trusted'],
            ['letter' => 'C', 'min' => 40, 'label' => 'Emerging'],
            ['letter' => 'D', 'min' => 0,  'label' => 'New / Insufficient data'],
        ],
        'components' => [
            ['key' => 'verification', 'weight' => 20, 'description' => 'KYC level (none/basic/verified) — third-party verification of identity, registration, and bank.'],
            ['key' => 'documents',    'weight' => 15, 'description' => 'Document completeness — certifications, licenses, insurance, EUDR DDS, ID, bank.'],
            ['key' => 'on_time',      'weight' => 25, 'description' => 'On-time-shipment rate over last 12 months. Requires ≥ 3 shipments to fully count.'],
            ['key' => 'disputes',     'weight' => 15, 'description' => 'Dispute outcome history. Starts at full marks, deducted per supplier-lost dispute.'],
            ['key' => 'response',     'weight' => 15, 'description' => 'Median minutes to first reply on inbound buyer messages.'],
            ['key' => 'repeat',       'weight' => 10, 'description' => 'Share of deals from repeat buyers — proxy for satisfaction.'],
        ],
        'data_sources' => [
            'KYC verification status (internal)',
            'Document records (ec_documents)',
            'Logistics shipments delivered_at vs eta (ec_logistics_shipments)',
            'Disputes with outcome (ec_disputes)',
            'Message timing (ec_messages)',
            'Deal counts (ec_deals)',
        ],
        'recompute_frequency' => 'Every 6 hours, server-side stored procedure.',
        'submit_external_score_endpoint' => 'POST /api/v1/trust-score/submit (for partners — CSCB, CQI, SCA, etc.)',
        'open' => true,
        'open_notes' => 'Methodology is published under CC BY 4.0. Anyone may fork or adopt. Equity Coffee will accept signed partner score submissions to enrich the score.',
    ]);
}
