# Equity Coffee — Database Audit

**Snapshot:** 240 tables, 97 INSERT seeds, ~1.4 MB schema dump.

---

## High-level observations

1. **Two parallel naming schemes** — modern `ec_*` (the bulk) and legacy bare names (`audit_log`, `blog_posts`, `coffee_submissions`, `users`, `subscriptions`, `app_settings`, `activity_logs`, `compliance_documents`, `contact_messages`, `contracts`, `coffee_lot_specs`, `donation_requests`, `admin_*`). Pick one — should be `ec_*` — and migrate. Right now drift between `ec_audit_log` and `audit_log` *is* a bug waiting to happen.
2. **5 overlapping logging tables**: `activity_logs`, `audit_log`, `ec_activity_feed`, `ec_activity_logs`, `ec_audit_log`. Pick one canonical write target (`ec_audit_log`) and one read target (`ec_activity_feed`).
3. **Strong domain modeling**: contracts have `versions`, `signatures`, `participants`, `milestones`, `comments`. Deals have `events`, `documents`, `messages`, `timeline`, `approvals`. Offers have `messages`, `documents`, `flags`, `invites`, `price_history`. Invoices have `items`, `payments`, `sequences`, `credit_notes`. Logistics has `requests`, `routes`, `shipments`. Disputes have `evidence`. **This is rare and valuable. Keep it.**
4. **Likely missing indexes** on hot foreign keys (see below).
5. **No partitioning** mentioned for `ec_audit_log`, `ec_messages`, `ec_notifications` which will balloon over years.
6. **Soft-delete pattern unclear** — recommend adopting `deleted_at TIMESTAMP NULL` consistently on entity tables.

---

## Tables to consolidate / drop

| Drop / merge | Into | Why |
|---|---|---|
| `audit_log` | `ec_audit_log` | duplicate |
| `activity_logs` | `ec_audit_log` | duplicate |
| `ec_activity_logs` | `ec_audit_log` | duplicate |
| `blog_posts` | `ec_blog_posts` | duplicate |
| `users` | `ec_users` | duplicate |
| `subscriptions` | `ec_subscriptions` (create if missing) | duplicate |
| `compliance_documents` | `ec_documents` (with `kind='compliance'`) | duplicate |
| `coffee_submissions` | `ec_lots` (with `status='draft'`) | redundant pipeline |
| `contact_messages` | `ec_inbox_messages` | duplicate |
| `admin_messages` | `ec_inbox_messages` | duplicate |
| `admin_activity_summary` | computed view over `ec_audit_log` | view, not table |
| `admin_badges` | `ec_user_badges` (rename) | naming consistency |
| `app_settings` | `ec_settings` (rename) | naming consistency |
| `contracts` | `ec_contracts` | legacy |
| `coffee_lot_specs` | `ec_lot_specs` (rename) | naming consistency |
| `donation_requests` | `ec_donations` (rename) | naming consistency |

Run as a *non-destructive* migration: create `ec_*` siblings if missing, copy data, repoint code, *then* drop legacy after a 30-day shadow period.

---

## Indexes to add (quick wins)

These are inferred from common query patterns on a marketplace; tune by running `EXPLAIN` on slow queries. Patch: `patches/sql/2026_indexes.sql`.

```sql
-- Marketplace browsing
CREATE INDEX idx_ec_lots_status_origin ON ec_lots (status, origin_country, created_at DESC);
CREATE INDEX idx_ec_lots_supplier ON ec_lots (supplier_id, status);
CREATE INDEX idx_ec_lots_score ON ec_lots (cupping_score) WHERE cupping_score IS NOT NULL;
CREATE INDEX idx_ec_offers_status_created ON ec_offers (status, created_at DESC);
CREATE INDEX idx_ec_offers_buyer ON ec_offers (buyer_id, status);
CREATE INDEX idx_ec_offers_lot ON ec_offers (lot_id);

-- Messaging hot path
CREATE INDEX idx_ec_messages_thread ON ec_messages (thread_id, created_at);
CREATE INDEX idx_ec_messages_recipient_unread ON ec_messages (recipient_id, read_at);
CREATE INDEX idx_ec_offer_messages_offer ON ec_offer_messages (offer_id, created_at);
CREATE INDEX idx_ec_deal_messages_deal ON ec_deal_messages (deal_id, created_at);

-- Notifications & feed
CREATE INDEX idx_ec_notifications_user_unread ON ec_notifications (user_id, read_at, created_at DESC);
CREATE INDEX idx_ec_activity_feed_user ON ec_activity_feed (user_id, created_at DESC);
CREATE INDEX idx_ec_audit_log_actor ON ec_audit_log (actor_id, created_at DESC);
CREATE INDEX idx_ec_audit_log_entity ON ec_audit_log (entity_type, entity_id, created_at DESC);

-- Deals & contracts
CREATE INDEX idx_ec_deals_buyer_status ON ec_deals (buyer_id, status);
CREATE INDEX idx_ec_deals_seller_status ON ec_deals (seller_id, status);
CREATE INDEX idx_ec_contracts_status ON ec_contracts (status, created_at DESC);
CREATE INDEX idx_ec_contract_milestones_due ON ec_contract_milestones (due_date, status);

-- Invoices
CREATE INDEX idx_ec_invoices_status_due ON ec_invoices (status, due_date);
CREATE INDEX idx_ec_invoices_company ON ec_invoices (company_id, status);
CREATE INDEX idx_ec_invoice_payments_invoice ON ec_invoice_payments (invoice_id, paid_at);

-- Logistics
CREATE INDEX idx_ec_logistics_shipments_status ON ec_logistics_shipments (status, eta);
CREATE INDEX idx_ec_logistics_requests_status ON ec_logistics_requests (status, created_at DESC);

-- Search-friendly
CREATE FULLTEXT INDEX ftx_ec_lots_search ON ec_lots (title, description, varietal, process);
CREATE FULLTEXT INDEX ftx_ec_offers_search ON ec_offers (title, description);
CREATE FULLTEXT INDEX ftx_ec_companies_search ON ec_companies (name, description);
CREATE FULLTEXT INDEX ftx_ec_blog_posts_search ON ec_blog_posts (title, excerpt, content);

-- KYC / Trust
CREATE INDEX idx_ec_companies_verified ON ec_companies (verification_status, country);
CREATE INDEX idx_ec_users_role ON ec_users (role, status);
```

> Replace column names with whatever your schema actually uses; the script in the patches folder is annotated with `-- TODO: confirm column name` where I'm guessing.

---

## Trust-score view

The single most valuable derived asset. Source signals:

- **Verification** (`ec_companies.verification_status`)
- **Document completeness** (`ec_documents` count by `company_id`, weighted by required types)
- **On-time shipments** (`ec_logistics_shipments`: `delivered_at <= eta` ratio over last 12 months)
- **Dispute outcomes** (`ec_disputes`: lost vs total ratio, inverted)
- **Sample-to-order conversion** (`ec_offers` where `from_sample=1` → `ec_deals`)
- **Response time** (median minutes between buyer message and seller reply in `ec_messages`)
- **Repeat-buyer share** (% of deals with same `buyer_id` more than once)

See `patches/sql/2026_trust_score.sql` for a starter materialized view + cron-refreshed table (`ec_supplier_trust_scores`).

---

## Partitioning suggestions (when tables > 50M rows)

```sql
ALTER TABLE ec_audit_log
  PARTITION BY RANGE (TO_DAYS(created_at)) (
    PARTITION p2025 VALUES LESS THAN (TO_DAYS('2026-01-01')),
    PARTITION p2026q1 VALUES LESS THAN (TO_DAYS('2026-04-01')),
    PARTITION p2026q2 VALUES LESS THAN (TO_DAYS('2026-07-01')),
    PARTITION p2026q3 VALUES LESS THAN (TO_DAYS('2026-10-01')),
    PARTITION p2026q4 VALUES LESS THAN (TO_DAYS('2027-01-01')),
    PARTITION pfuture VALUES LESS THAN MAXVALUE
  );
```
Apply same to `ec_messages`, `ec_notifications`, `ec_activity_feed` once they exceed 5M rows.

---

## Backup / DR

- `mysqldump --single-transaction --routines --events --quick --hex-blob` nightly.
- Encrypt + push to off-site (S3 with SSE-KMS).
- Test restore once a quarter (`./scripts/dr_restore_drill.sh`).
- Keep 30 daily, 12 monthly, 5 yearly.

---

## Post-cleanup verification

```sql
-- count rows per "duplicate" pair to confirm safe drop
SELECT 'audit_log' src, COUNT(*) c FROM audit_log UNION ALL
SELECT 'ec_audit_log',     COUNT(*)   FROM ec_audit_log;

-- foreign keys still valid?
SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = 'equiqvhk_equitycoffee'
  AND REFERENCED_TABLE_NAME IS NOT NULL
  AND REFERENCED_TABLE_NAME LIKE '%log%';
```

Drop only after both legacy and new tables match counts and no code path writes to legacy for 30 days.
