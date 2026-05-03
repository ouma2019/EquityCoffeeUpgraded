-- ============================================================================
-- Equity Coffee — Phase 2b: WhatsApp + SMS + Producer Financing
-- (cPanel-only — no external paid dependencies required)
-- Apply AFTER 2026_phase1_schema.sql.
-- ============================================================================

-- ---- WhatsApp / SMS abstraction ----------------------------------------
CREATE TABLE IF NOT EXISTS ec_messaging_log (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    direction     ENUM('inbound','outbound') NOT NULL,
    channel       ENUM('whatsapp','sms','email') NOT NULL,
    driver        VARCHAR(40) NOT NULL,            -- 'log','twilio','vonage','africastalking','manual'
    from_party    VARCHAR(80) NULL,                -- E.164 or email
    to_party      VARCHAR(80) NULL,
    user_id       BIGINT UNSIGNED NULL,
    company_id    BIGINT UNSIGNED NULL,
    context_kind  VARCHAR(40) NULL,                -- e.g. 'lot','offer','rfq','financing'
    context_id    BIGINT UNSIGNED NULL,
    body          TEXT NOT NULL,
    status        ENUM('queued','sent','delivered','failed','received') NOT NULL DEFAULT 'queued',
    error         VARCHAR(2000) NULL,
    provider_id   VARCHAR(120) NULL,               -- provider message id when integrated
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user (user_id, created_at),
    KEY idx_company (company_id, created_at),
    KEY idx_channel_status (channel, status, created_at),
    KEY idx_context (context_kind, context_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Click-to-WhatsApp tracking (for analytics — no PII stored)
CREATE TABLE IF NOT EXISTS ec_whatsapp_clicks (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_kind   VARCHAR(40) NOT NULL,            -- 'lot','offer','supplier','partner'
    target_id     BIGINT UNSIGNED NOT NULL,
    company_id    BIGINT UNSIGNED NULL,            -- recipient supplier
    user_id       BIGINT UNSIGNED NULL,            -- clicker (if logged in)
    referrer      VARCHAR(255) NULL,
    user_agent    VARCHAR(255) NULL,
    ip_hash       CHAR(64) NULL,                   -- sha256(ip + salt)
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_target (target_kind, target_id, created_at),
    KEY idx_company (company_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Optional: per-company verified WhatsApp number (separate from public phone)
ALTER TABLE ec_companies
    ADD COLUMN IF NOT EXISTS whatsapp_e164      VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS whatsapp_verified  TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS whatsapp_languages VARCHAR(120) NULL DEFAULT 'en',
    ADD COLUMN IF NOT EXISTS preferred_channel  ENUM('email','whatsapp','sms','inplatform') NOT NULL DEFAULT 'inplatform';

-- ---- Producer Financing referral ---------------------------------------
CREATE TABLE IF NOT EXISTS ec_financing_leads (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         BIGINT UNSIGNED NULL,
    company_id      BIGINT UNSIGNED NULL,
    contact_name    VARCHAR(160) NOT NULL,
    contact_email   VARCHAR(255) NOT NULL,
    contact_phone   VARCHAR(40) NULL,
    country         CHAR(2) NOT NULL,
    cooperative     VARCHAR(255) NULL,
    members_count   INT UNSIGNED NULL,
    request_type    ENUM('working_capital','pre_harvest','post_harvest','equipment','other') NOT NULL,
    amount_usd      DECIMAL(12,2) NULL,
    currency        CHAR(3) NOT NULL DEFAULT 'USD',
    purpose         TEXT NULL,
    backing_contracts JSON NULL,                   -- linked ec_contracts ids
    backing_lots      JSON NULL,                   -- linked ec_lots ids
    has_kyc         TINYINT(1) NOT NULL DEFAULT 0,
    has_audit       TINYINT(1) NOT NULL DEFAULT 0,
    consent_share   TINYINT(1) NOT NULL DEFAULT 0,
    referral_partner VARCHAR(80) NULL,             -- selected DFI / fintech partner code
    status          ENUM('new','reviewing','partner_intro','partner_engaged','funded','rejected','withdrawn')
                    NOT NULL DEFAULT 'new',
    notes           TEXT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_status (status, created_at),
    KEY idx_country (country, status),
    KEY idx_company (company_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Audit trail (every status change captured)
CREATE TABLE IF NOT EXISTS ec_financing_events (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id     BIGINT UNSIGNED NOT NULL,
    actor_id    BIGINT UNSIGNED NULL,
    kind        VARCHAR(40) NOT NULL,            -- 'status_change','note','email_sent','intro_sent'
    payload     JSON NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lead (lead_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- DFI / fintech referral partners (admin-managed)
CREATE TABLE IF NOT EXISTS ec_financing_partners (
    code            VARCHAR(40) PRIMARY KEY,
    name            VARCHAR(255) NOT NULL,
    description     TEXT NULL,
    countries       VARCHAR(255) NULL,           -- comma list of ISO2, e.g. 'ET,KE,UG'
    min_amount_usd  DECIMAL(12,2) NULL,
    max_amount_usd  DECIMAL(12,2) NULL,
    contact_email   VARCHAR(255) NOT NULL,
    intro_template  TEXT NULL,                   -- {{lead_name}}, {{country}}, {{amount}} etc.
    referral_fee_pct DECIMAL(5,2) NOT NULL DEFAULT 1.00,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
