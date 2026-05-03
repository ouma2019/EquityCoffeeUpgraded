-- ============================================================================
-- Equity Coffee — Performance Indexes (2026-01)
-- Apply during a low-traffic window. CREATE INDEX is online on InnoDB
-- (MySQL 5.6+) but plan for ~5–60 seconds per index on large tables.
--
-- Verify column names match your schema. Lines marked  --!  are most likely
-- to need column-name tweaks.
-- ============================================================================

-- Marketplace browse
CREATE INDEX idx_ec_lots_status_origin     ON ec_lots (status, origin_country, created_at);   --! confirm columns
CREATE INDEX idx_ec_lots_supplier_status   ON ec_lots (supplier_id, status);
CREATE INDEX idx_ec_lots_score             ON ec_lots (cupping_score);                         --! optional

CREATE INDEX idx_ec_offers_status_created  ON ec_offers (status, created_at);
CREATE INDEX idx_ec_offers_buyer_status    ON ec_offers (buyer_id, status);
CREATE INDEX idx_ec_offers_lot             ON ec_offers (lot_id);

-- Messaging
CREATE INDEX idx_ec_messages_thread        ON ec_messages (thread_id, created_at);
CREATE INDEX idx_ec_messages_recipient     ON ec_messages (recipient_id, read_at);
CREATE INDEX idx_ec_offer_messages_offer   ON ec_offer_messages (offer_id, created_at);
CREATE INDEX idx_ec_deal_messages_deal     ON ec_deal_messages (deal_id, created_at);

-- Notifications & feeds
CREATE INDEX idx_ec_notifications_user     ON ec_notifications (user_id, read_at, created_at);
CREATE INDEX idx_ec_activity_feed_user     ON ec_activity_feed (user_id, created_at);
CREATE INDEX idx_ec_audit_log_actor        ON ec_audit_log (actor_id, created_at);
CREATE INDEX idx_ec_audit_log_entity       ON ec_audit_log (entity_type, entity_id, created_at);

-- Deals & contracts
CREATE INDEX idx_ec_deals_buyer_status     ON ec_deals (buyer_id, status);
CREATE INDEX idx_ec_deals_seller_status    ON ec_deals (seller_id, status);
CREATE INDEX idx_ec_contracts_status       ON ec_contracts (status, created_at);
CREATE INDEX idx_ec_contract_milestones_due ON ec_contract_milestones (due_date, status);

-- Invoices & payments
CREATE INDEX idx_ec_invoices_status_due    ON ec_invoices (status, due_date);
CREATE INDEX idx_ec_invoices_company       ON ec_invoices (company_id, status);
CREATE INDEX idx_ec_invoice_payments_inv   ON ec_invoice_payments (invoice_id, paid_at);

-- Logistics
CREATE INDEX idx_ec_logistics_shipments_st ON ec_logistics_shipments (status, eta);
CREATE INDEX idx_ec_logistics_requests_st  ON ec_logistics_requests (status, created_at);

-- KYC / Trust
CREATE INDEX idx_ec_companies_verified     ON ec_companies (verification_status, country);
CREATE INDEX idx_ec_users_role_status      ON ec_users (role, status);

-- Disputes
CREATE INDEX idx_ec_disputes_deal_status   ON ec_disputes (deal_id, status);

-- Search-friendly fulltext (MySQL 5.6+ InnoDB)
ALTER TABLE ec_lots         ADD FULLTEXT INDEX ftx_ec_lots_search   (title, description, varietal, process);  --! confirm columns
ALTER TABLE ec_offers       ADD FULLTEXT INDEX ftx_ec_offers_search (title, description);
ALTER TABLE ec_companies    ADD FULLTEXT INDEX ftx_ec_companies    (name, description);
ALTER TABLE ec_blog_posts   ADD FULLTEXT INDEX ftx_ec_blog_posts   (title, excerpt, content);
