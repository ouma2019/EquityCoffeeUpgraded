-- ============================================================================
-- Equity Coffee — Phase 1+2+3 Schema Additions (2026-01)
-- Apply AFTER 2026_indexes.sql and 2026_trust_score.sql.
-- All new tables prefixed `ec_` for consistency.
-- ============================================================================

-- ---- API keys -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS ec_api_keys (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id    BIGINT UNSIGNED NULL,
    label         VARCHAR(120) NOT NULL,
    key_hash      CHAR(64) NOT NULL,                          -- sha256 of the raw key
    key_prefix    VARCHAR(20) NOT NULL,                       -- e.g. ec_live_AB12 (display)
    plan          ENUM('free','pro','enterprise') NOT NULL DEFAULT 'free',
    scopes        VARCHAR(500) NOT NULL DEFAULT 'read:lots,read:offers,read:suppliers',
    last_used_at  TIMESTAMP NULL,
    call_count    BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at    TIMESTAMP NULL,
    UNIQUE KEY uk_key_hash (key_hash),
    KEY idx_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Webhooks -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS ec_webhooks (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id    BIGINT UNSIGNED NOT NULL,
    url           VARCHAR(2048) NOT NULL,
    events        VARCHAR(500) NOT NULL,                       -- comma-separated, '*' = all
    secret        VARCHAR(128) NOT NULL,                       -- HMAC-SHA256 secret
    last_status   SMALLINT NULL,
    last_at       TIMESTAMP NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at    TIMESTAMP NULL,
    KEY idx_company_active (company_id, revoked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_webhook_deliveries (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    webhook_id      BIGINT UNSIGNED NOT NULL,
    event           VARCHAR(80) NOT NULL,
    payload         MEDIUMTEXT NOT NULL,
    http_status     SMALLINT NULL,
    error           VARCHAR(2000) NULL,
    latency_ms      INT NULL,
    attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    delivered_at    TIMESTAMP NULL,
    next_retry_at   TIMESTAMP NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_retry (next_retry_at, attempts),
    KEY idx_webhook (webhook_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Saved searches -----------------------------------------------------
CREATE TABLE IF NOT EXISTS ec_saved_searches (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       BIGINT UNSIGNED NOT NULL,
    label         VARCHAR(160) NOT NULL,
    filters_json  TEXT NOT NULL,
    notify_email  TINYINT(1) NOT NULL DEFAULT 1,
    notify_push   TINYINT(1) NOT NULL DEFAULT 0,
    last_match_id BIGINT UNSIGNED NULL,
    last_run_at   TIMESTAMP NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Push subscriptions -------------------------------------------------
CREATE TABLE IF NOT EXISTS ec_push_subscriptions (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     BIGINT UNSIGNED NOT NULL,
    endpoint    VARCHAR(500) NOT NULL,
    p256dh      VARCHAR(255) NOT NULL,
    auth        VARCHAR(255) NOT NULL,
    user_agent  VARCHAR(500) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_endpoint (endpoint(255)),
    KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Mail queue (uses ec_mail_log if you already have one) --------------
CREATE TABLE IF NOT EXISTS ec_mail_queue (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    to_email    VARCHAR(255) NOT NULL,
    subject     VARCHAR(255) NOT NULL,
    body_html   MEDIUMTEXT NOT NULL,
    body_text   MEDIUMTEXT NULL,
    template    VARCHAR(80) NULL,
    status      ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    error       VARCHAR(2000) NULL,
    next_try_at TIMESTAMP NULL,
    sent_at     TIMESTAMP NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_status_due (status, next_try_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- AI Copilot query log ----------------------------------------------
CREATE TABLE IF NOT EXISTS ec_copilot_queries (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    api_key_id      BIGINT UNSIGNED NULL,
    user_id         BIGINT UNSIGNED NULL,
    company_id      BIGINT UNSIGNED NULL,
    query           VARCHAR(800) NOT NULL,
    filters         TEXT NULL,
    matches_count   SMALLINT NOT NULL DEFAULT 0,
    rating          TINYINT NULL,                            -- thumbs up/down
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_company (company_id, created_at),
    KEY idx_api_key (api_key_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- EUDR Dossiers ------------------------------------------------------
CREATE TABLE IF NOT EXISTS ec_eudr_dossiers (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id    BIGINT UNSIGNED NOT NULL,
    api_key_id    BIGINT UNSIGNED NULL,
    lot_id        BIGINT UNSIGNED NULL,
    producer      JSON NOT NULL,
    commodity     JSON NOT NULL,
    geolocations  JSON NOT NULL,
    supply_chain  JSON NOT NULL,
    risk_score    DECIMAL(5,2) NULL,
    pdf_path      VARCHAR(500) NULL,
    public_token  CHAR(40) NULL,
    status        ENUM('draft','ready_for_signature','signed','submitted','rejected','accepted')
                  NOT NULL DEFAULT 'draft',
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_public_token (public_token),
    KEY idx_company_status (company_id, status, created_at),
    KEY idx_lot (lot_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Pricing tiers (server-of-record for plans) -------------------------
CREATE TABLE IF NOT EXISTS ec_plans (
    code          VARCHAR(40) PRIMARY KEY,
    label         VARCHAR(120) NOT NULL,
    monthly_usd   DECIMAL(8,2) NOT NULL,
    annual_usd    DECIMAL(8,2) NOT NULL,
    features_json JSON NOT NULL,
    sort_order    SMALLINT NOT NULL DEFAULT 100,
    is_active     TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO ec_plans (code, label, monthly_usd, annual_usd, features_json, sort_order) VALUES
('free', 'Free', 0.00, 0.00, JSON_OBJECT(
    'lots_visible', 5, 'contact_unlocks_per_month', 3, 'trust_score', 'basic',
    'eudr_dossiers_per_month', 1, 'logistics_quotes', false, 'reports', 'monthly',
    'escrow_fee_pct', 1.5, 'api_rate_per_minute', 60, 'copilot_queries_per_day', 5
), 10),
('pro', 'Pro', 99.00, 990.00, JSON_OBJECT(
    'lots_visible', null, 'contact_unlocks_per_month', 50, 'trust_score', 'full',
    'eudr_dossiers_per_month', null, 'logistics_quotes', true, 'reports', 'weekly',
    'escrow_fee_pct', 1.0, 'api_rate_per_minute', 600, 'copilot_queries_per_day', 200,
    'webhooks', true, 'public_api', true
), 20),
('enterprise', 'Enterprise', 499.00, 4990.00, JSON_OBJECT(
    'lots_visible', null, 'contact_unlocks_per_month', null, 'trust_score', 'full+api',
    'eudr_dossiers_per_month', null, 'logistics_quotes', true, 'reports', 'real-time',
    'escrow_fee_pct', 0.5, 'api_rate_per_minute', 6000, 'copilot_queries_per_day', null,
    'webhooks', true, 'public_api', true, 'dedicated_csm', true, 'custom_eudr_fields', true,
    'sso', true
), 30)
ON DUPLICATE KEY UPDATE
    label=VALUES(label), monthly_usd=VALUES(monthly_usd), annual_usd=VALUES(annual_usd),
    features_json=VALUES(features_json), sort_order=VALUES(sort_order), is_active=1;

-- ---- Lot share QR codes (used on supplier storefronts) -----------------
CREATE TABLE IF NOT EXISTS ec_share_codes (
    code        CHAR(12) PRIMARY KEY,
    kind        ENUM('lot','offer','supplier','dossier') NOT NULL,
    target_id   BIGINT UNSIGNED NOT NULL,
    created_by  BIGINT UNSIGNED NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_target (kind, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Coffee Pulse public stats cache (refreshed by cron) ---------------
CREATE TABLE IF NOT EXISTS ec_pulse_stats (
    metric       VARCHAR(80) PRIMARY KEY,
    value_json   JSON NOT NULL,
    computed_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
