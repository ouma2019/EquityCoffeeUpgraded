# Equity Coffee — Full Upgrade Pack (v2)

> Complete drop-in upgrade for the cPanel `public_html/`. Phase 0 (security + SEO + PWA) + Phase 1 (consolidation) + Phase 2 (differentiators) + Phase 3 (ecosystem moves).

**Goal:** make Equity Coffee the **trade infrastructure of the coffee industry** — not just a marketplace.

---

## What's inside

### 📚 Strategy & audit (8 docs)
| File | What it covers |
|---|---|
| `ANALYSIS.md` | Deep audit — what works, what's blocking, what to do |
| `ROADMAP.md` | 90-day phased plan (Phase 0 → Phase 3) with effort/impact ratings |
| `SECURITY_AUDIT.md` | 15 findings (P0–P2) with concrete fixes |
| `SEO_AUDIT.md` | Site-wide + page-by-page SEO playbook + content moats |
| `DB_AUDIT.md` | Schema rationalization, index plan, partitioning |
| `QUICK_WINS.md` | 10 changes one developer can ship in a week |
| `INSTALL.md` | Phase 0 install (security + robots + PWA + indexes) |
| `INSTALL_PHASE2.md` | Phase 1 + 2 + 3 install (this big upgrade) |
| `API_DOCS.md` | Full Public API v1 reference + client examples |

### 🛡️ Phase 0 patches (security + SEO + perf)
- `patches/root/.htaccess` (security headers, pretty URLs, caching, gzip+brotli, deny dotfiles/bak/sql)
- `patches/root/uploads.htaccess` (no PHP execution in uploads)
- `patches/root/robots.txt` + `patches/api/sitemap.php` (dynamic sitemap)
- `patches/root/manifest.webmanifest` + `patches/root/sw.js` + `patches/root/offline.html` + `patches/js/ec-pwa.js` (full PWA)
- `patches/inc/config.php` (no-fallback secrets loader)
- `patches/inc/seo_head.php` (shared SEO `<head>`)
- `patches/api/_security.php` (CSRF + rate limit + idempotency)
- `patches/css/ec-improvements.css` (a11y, dark mode polish, trust badge)
- `patches/js/ec-analytics.js` (PostHog event taxonomy)
- `patches/sql/2026_indexes.sql` (25 hot-path indexes + fulltext)
- `patches/sql/2026_trust_score.sql` (trust-score computation procedure)

### 🚀 Phase 1 + 2 + 3 patches (the upgrade itself)

#### Public API v1
- `patches/api/v1/index.php` — router
- `patches/api/v1/_lib.php` — auth + rate limit + JSON helpers
- `patches/api/v1/lots.php` — list/get lots
- `patches/api/v1/offers.php` — list/get offers
- `patches/api/v1/suppliers.php` — supplier directory + trust score detail
- `patches/api/v1/trust.php` — Open Trust Standard methodology
- `patches/api/v1/intelligence.php` — Coffee Intelligence (price index, demand)
- `patches/api/v1/copilot.php` — **AI Deal Copilot** (gpt-5.2)
- `patches/api/v1/eudr.php` — **EUDR-as-a-Service** dossier creation
- `patches/api/v1/webhooks.php` — webhook subscription CRUD
- `patches/api/v1/openapi.php` — OpenAPI 3.1 spec
- `patches/api/_webhook_dispatch.php` — fire helper with HMAC signing
- `patches/api/copilot_relay.php` — session-auth relay (no API key needed)
- `patches/api/push_subscribe.php` — Web Push subscription
- `patches/api/pulse_stats.php` — public Coffee Pulse stats
- `patches/api/sse/notifications.php` — Server-Sent Events stream
- `patches/api/admin/api_key_issue.php` — admin key issuance

#### Background workers (cron)
- `patches/cron/pulse_recompute.php` — refresh Coffee Pulse cache (hourly)
- `patches/cron/mail_worker.php` — Zoho SMTP + Resend fallback (5 min)
- `patches/cron/saved_search_matcher.php` — match new lots to saved searches (hourly)
- `patches/cron/webhook_retry.php` — retry failed deliveries with backoff (5 min)

#### New public pages
- `patches/public/index.html` — collapsed home (1 hero + AI copilot + 3 role cards)
- `patches/public/pricing.html` — single Free/Pro/Enterprise pricing
- `patches/public/coffee-pulse.html` — public live stats dashboard
- `patches/public/eudr-service.html` — EUDR-as-a-Service marketing landing
- `patches/public/api-developers.html` — developer portal

#### JS components
- `patches/js/ec-copilot.js` — drop-in AI copilot widget
- `patches/js/ec-trust-score.js` — drop-in trust badge

#### Schema
- `patches/sql/2026_phase1_schema.sql` — adds `ec_api_keys`, `ec_webhooks`, `ec_webhook_deliveries`, `ec_saved_searches`, `ec_push_subscriptions`, `ec_mail_queue`, `ec_copilot_queries`, `ec_eudr_dossiers`, `ec_plans`, `ec_share_codes`, `ec_pulse_stats`

#### Helpers
- `patches/inc/_mail_queue.php` — mail queue enqueue helper

---

## Where to start

1. **Read `ANALYSIS.md`** to understand the *why*.
2. **Apply `INSTALL.md` (Phase 0)** — security, robots, PWA, indexes, trust score.
3. **Apply `INSTALL_PHASE2.md` (Phase 1 + 2 + 3)** — API, copilot, pricing, pulse, EUDR, webhooks, real-time.
4. **Issue an API key** and start integrating.
5. **Tell the world** — your developer portal at `/api-developers.html` is press-ready.

---

## Cost summary

| Item | Cost |
|---|---|
| OpenAI gpt-5.2 (AI Copilot) | $0.02 / search · $50/mo at moderate volume |
| Resend email (fallback) | Free up to 3k/mo |
| PostHog analytics | Free up to 1M events |
| Everything else | $0 (existing cPanel) |

**Incremental monthly cost: $50–$80/mo at moderate volume.**

---

## What this enables you to claim publicly

- "First open coffee trade API" — every endpoint documented, OpenAPI 3.1 spec.
- "Open Trust Standard" — published under CC BY 4.0.
- "AI deal copilot" — natural-language coffee sourcing.
- "EUDR-as-a-Service" — productized dossier flow ($49/lot or $499/mo).
- "Coffee Pulse" — public live stats, free for press / research.
- "Real-time deal rooms" — server-sent events.
- "Installable mobile app" — PWA with push notifications.
- "1.0% escrow fee on Pro" — cheaper than wire transfers, settles internationally.

---

## TL;DR

Equity Coffee, after this pack, is no longer "a coffee marketplace." It's the **trade layer** other coffee businesses build on top of:

- Buyers source via AI copilot in plain English.
- Suppliers compete on a public, open trust score.
- Anyone can spin up an EUDR dossier for $49.
- Developers integrate via a documented v1 API with webhooks.
- Customs auditors can verify dossiers via signed public proof URLs.
- Press can cite live stats from Coffee Pulse.
- Producers in origin countries install the PWA and get push notifications when their coffee gets an offer.

That's an ecosystem.

— Built for Equity Coffee · Jan 2026
