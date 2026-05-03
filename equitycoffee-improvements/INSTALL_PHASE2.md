# Equity Coffee — Phase 1 + 2 + 3 Install Guide

This is the **full upgrade pack** that takes Equity Coffee from "deeply-built B2B platform" to **category-leading coffee trade ecosystem**. Apply *after* the Phase 0 patches (security headers, robots.txt, PWA, indexes, trust score schema).

> **Backup first.** `mysqldump $DB > before-v2.sql && tar -czf html-before-v2.tgz public_html/`

---

## What ships in this pack

### Public API v1 (`/api/v1/`)
| Endpoint | What it does |
|---|---|
| `GET /api/v1/lots` | List & filter verified lots |
| `GET /api/v1/lots/{id}` | Get single lot |
| `GET /api/v1/offers` | List offers |
| `GET /api/v1/suppliers[/{slug}[/trust-score]]` | Supplier directory + trust score |
| `GET /api/v1/trust-score` | **Open Trust Standard** methodology (CC BY 4.0) |
| `GET /api/v1/intelligence/{index,origins/{country},demand}` | Coffee Intelligence |
| `POST /api/v1/copilot/search` | **AI Deal Copilot** (gpt-5.2) — natural-language search |
| `POST /api/v1/copilot/match` | Match a lot to open buyer RFQs |
| `POST /api/v1/eudr/dossier` | **EUDR-as-a-Service** create dossier |
| `GET /api/v1/eudr/dossier/{id}` | Get dossier |
| `GET/POST/DELETE /api/v1/webhooks` | HMAC-signed webhook subscriptions |
| `GET /api/v1/openapi.json` | Full OpenAPI 3.1 spec |

### Real-time
- `/api/sse/notifications.php` — Server-Sent Events stream (no Redis/Pusher needed; cPanel-friendly).

### Public pages
- `index.html` — collapsed home (1 hero, 1 trade flow, 1 AI copilot, 1 role grid).
- `pricing.html` — single Free / Pro / Enterprise page.
- `coffee-pulse.html` — public live stats dashboard.
- `eudr-service.html` — EUDR-as-a-Service landing.
- `api-developers.html` — developer portal.

### Background workers (cron)
- `cron/pulse_recompute.php` — refresh Coffee Pulse cache (hourly).
- `cron/mail_worker.php` — send queued email via Zoho SMTP, fallback Resend (every 5 min).
- `cron/saved_search_matcher.php` — match new lots to saved searches (hourly).
- `cron/webhook_retry.php` — retry failed webhook deliveries (every 5 min).

### Schema additions
- `sql/2026_phase1_schema.sql` — adds `ec_api_keys`, `ec_webhooks`, `ec_webhook_deliveries`, `ec_saved_searches`, `ec_push_subscriptions`, `ec_mail_queue`, `ec_copilot_queries`, `ec_eudr_dossiers`, `ec_plans`, `ec_share_codes`, `ec_pulse_stats`.

### JS components
- `js/ec-copilot.js` — drop-in AI copilot widget (`<div id="ec-copilot"></div>`).
- `js/ec-trust-score.js` — drop-in trust badge (`<span data-ec-trust="<slug>"></span>`).

---

## Step-by-step

### 1. Apply schema (5 min)

```bash
mysql $DB_NAME < patches/sql/2026_phase1_schema.sql
```

(Already applied `2026_indexes.sql` and `2026_trust_score.sql` from Phase 0 first.)

### 2. Drop the API v1 (10 min)

```bash
cp -r patches/api/v1            public_html/api/v1
cp    patches/api/_webhook_dispatch.php   public_html/api/_webhook_dispatch.php
cp    patches/api/copilot_relay.php       public_html/api/copilot_relay.php
cp    patches/api/push_subscribe.php      public_html/api/push_subscribe.php
cp    patches/api/pulse_stats.php         public_html/api/pulse_stats.php
mkdir -p public_html/api/sse
cp    patches/api/sse/notifications.php   public_html/api/sse/notifications.php
mkdir -p public_html/api/admin
cp    patches/api/admin/api_key_issue.php public_html/api/admin/api_key_issue.php
cp    patches/inc/_mail_queue.php         public_html/inc/_mail_queue.php
```

Also add `RewriteRule ^api/v1/(.*)$ api/v1/index.php/$1 [L,QSA]` to your root `.htaccess` (the Phase 0 `.htaccess` already includes generic pretty-URL rules; append this one).

### 3. Configure secrets (5 min)

In `/home/$USER/private/ec-secrets.php` (outside web root) add:

```php
define('OPENAI_API_KEY', 'sk-...');           // from https://platform.openai.com/api-keys
define('OPENAI_COPILOT_MODEL', 'gpt-5.2');    // optional override
define('RESEND_API_KEY', 're_...');           // optional fallback transport
define('ZOHO_SMTP_USER', 'noreply@equitycoffee.coffee');
define('ZOHO_SMTP_PASS', '<app-password>');
define('VAPID_PUBLIC_KEY', '<base64url>');    // optional, for Web Push
define('VAPID_PRIVATE_KEY', '<base64url>');
```

> **Important note about the AI Copilot:** Your platform is PHP on cPanel, so the Emergent Universal LLM key (Python-only) won't work directly here. You'll need your own OpenAI API key. Cost is small (~$0.01–$0.05 per copilot search).

### 4. Drop the new public pages (10 min)

```bash
cp patches/public/index.html           public_html/index.html        # backup the old first!
cp patches/public/pricing.html         public_html/pricing.html
cp patches/public/coffee-pulse.html    public_html/coffee-pulse.html
cp patches/public/eudr-service.html    public_html/eudr-service.html
cp patches/public/api-developers.html  public_html/api-developers.html
```

The new `index.html` collapses 8 hero sections into 3 — replaces the old home. Move the old hero sections you still want into `/about.html` or `/impact.html`.

### 5. Drop the JS widgets (5 min)

```bash
cp patches/js/ec-copilot.js       public_html/js/ec-copilot.js
cp patches/js/ec-trust-score.js   public_html/js/ec-trust-score.js
```

Add to any page `<head>`:
```html
<script src="/js/ec-copilot.js" defer></script>
<script src="/js/ec-trust-score.js" defer></script>
```

Use:
```html
<!-- AI copilot widget -->
<div id="ec-copilot"></div>

<!-- Trust badge anywhere supplier appears -->
<span data-ec-trust="bonita-coffee-co"></span>
```

### 6. Schedule cron jobs (10 min)

cPanel → Cron jobs → add:

```cron
# Refresh Coffee Pulse public stats hourly
0 * * * * /usr/local/bin/php /home/$USER/public_html/cron/pulse_recompute.php >/dev/null 2>&1

# Send queued email every 5 minutes
*/5 * * * * /usr/local/bin/php /home/$USER/public_html/cron/mail_worker.php >/dev/null 2>&1

# Match saved searches every hour
15 * * * * /usr/local/bin/php /home/$USER/public_html/cron/saved_search_matcher.php >/dev/null 2>&1

# Retry failed webhook deliveries every 5 minutes
*/5 * * * * /usr/local/bin/php /home/$USER/public_html/cron/webhook_retry.php >/dev/null 2>&1

# Recompute trust scores every 6 hours (from Phase 0)
0 */6 * * * mysql -u $DB_USER -p$DB_PASS $DB_NAME -e "CALL sp_recompute_trust_scores()" >/dev/null 2>&1

# Recompute Coffee Pulse cache nightly (deep refresh)
30 2 * * * /usr/local/bin/php /home/$USER/public_html/cron/pulse_recompute.php >/dev/null 2>&1
```

### 7. Issue your first API key (3 min)

While logged in as admin:

```bash
curl -X POST https://equitycoffee.coffee/api/admin/api_key_issue.php \
  -H "Content-Type: application/json" \
  --cookie "PHPSESSID=<your_admin_session>" \
  -d '{"label":"My first key","plan":"pro","scopes":["read:lots","read:offers","read:suppliers","read:intelligence","copilot:search","webhooks:write"]}'
```

Save the returned `key` — it cannot be re-shown.

### 8. Test the API (3 min)

```bash
KEY="ec_live_..."
curl "https://equitycoffee.coffee/api/v1/" -H "Authorization: Bearer $KEY" | jq .
curl "https://equitycoffee.coffee/api/v1/lots?origin=Ethiopia&min_score=84" -H "Authorization: Bearer $KEY" | jq .
curl -X POST https://equitycoffee.coffee/api/v1/copilot/search \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"query":"84+ washed Ethiopian SHB under $5/lb"}' | jq .
```

### 9. Visit the new pages

- https://equitycoffee.coffee/ (new collapsed home with AI copilot)
- https://equitycoffee.coffee/coffee-pulse.html
- https://equitycoffee.coffee/pricing.html
- https://equitycoffee.coffee/eudr-service.html
- https://equitycoffee.coffee/api-developers.html
- https://equitycoffee.coffee/api/v1/openapi.json

---

## Sanity checks

```bash
# API root
curl https://equitycoffee.coffee/api/v1/

# Open Trust Standard (no auth needed)
curl https://equitycoffee.coffee/api/v1/trust-score | jq .

# Coffee Pulse
curl https://equitycoffee.coffee/api/pulse_stats.php | jq .

# OpenAPI
curl https://equitycoffee.coffee/api/v1/openapi.json | jq '.info'

# Cron logs
tail -50 ~/public_html/storage/logs/*.log
```

---

## Rollback

| Step | Roll back |
|---|---|
| Schema | `DROP TABLE ec_api_keys, ec_webhooks, …` (script-level rollback in `2026_phase1_schema.sql` is non-destructive — `IF NOT EXISTS` so just drop manually) |
| Code | `mv public_html/api/v1 ~/private/v1.bak` etc. |
| Pages | restore originals from your backup tarball |
| Cron | remove the rows from cPanel Cron |

---

## What changes for users right away

| Before | After |
|---|---|
| Home = 8 hero sections, 100 KB, 8 different CTAs | Single hero + AI copilot + 3 role cards |
| Pricing scattered across 5 URLs | One `/pricing` page, 3 tiers, billing toggle |
| No public API | `/api/v1/*` with key, scopes, OpenAPI 3.1, webhooks |
| Suppliers comparable only by gut feel | **Trust Score 0–100 badge** with public methodology |
| RFQ search = manual filtering | AI Copilot in plain English |
| EUDR locked inside the platform | Standalone `/eudr-service.html` + paid API |
| No public stats | `/coffee-pulse.html` updated hourly |
| Email sending blocking, no fallback | Queue + Zoho/Resend dual transport |
| Polling for updates | Server-Sent Events stream |

---

## Cost & budget guidance

| Item | Cost |
|---|---|
| OpenAI gpt-5.2 (Copilot) | ~$0.02/search · ~$50/mo at 100 daily searches |
| Resend (email fallback) | Free tier: 3k emails/month; $20/mo for 50k |
| PostHog (analytics, Phase 0) | Free tier: 1M events; self-host = free |
| All other infra | $0 — runs on existing cPanel |

Total **incremental** monthly cost to fully run the upgrade pack at moderate volume: **$50–$80/mo**.

---

Read next:
- `ANALYSIS.md` — original audit
- `ROADMAP.md` — full 90-day plan (Phase 0 → Phase 3)
- `INSTALL.md` — Phase 0 install
- `INSTALL_PHASE2.md` — this doc (Phase 1 + 2 + 3)
- `API_DOCS.md` — endpoint reference & client examples
