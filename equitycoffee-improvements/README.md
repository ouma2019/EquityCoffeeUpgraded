# Equity Coffee — Platform Upgrade Pack

> **Drop-in upgrade for Equity Coffee** that takes a deeply-built B2B coffee marketplace into the **trade infrastructure of the coffee industry** — runnable on bare cPanel with **zero ongoing third-party costs**.

[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Stack: PHP 8 / MySQL / cPanel](https://img.shields.io/badge/Stack-PHP%208%20%E2%80%A2%20MySQL%20%E2%80%A2%20cPanel-3E2723)](#)
[![Cost to run](https://img.shields.io/badge/Cost%20to%20run-%240%2Fmonth-4B5320)](#)

---

## What this gives Equity Coffee

| Before | After (this pack) |
|---|---|
| Hardcoded DB password in fallback config; no CSP, CSRF, or rate-limit | Hardened: secrets out of web root, CSP/HSTS/XFO, CSRF + token-bucket limiter, locked uploads |
| 326 unlinked HTML pages, no robots/sitemap, query-string URLs | Pretty URLs (`/lot/yirgacheffe-g1-42`), dynamic sitemap, structured-data ready |
| 8-section home page, scattered pricing | Single hero + AI Copilot + 3-role grid; **one** `/pricing` page (Free / Pro / Enterprise) |
| Suppliers comparable only by gut feel | **Open Trust Score 0–100** on every supplier (CC BY 4.0 methodology) |
| RFQ search = manual filtering | **AI Deal Copilot** (or **free keyword fallback** when no LLM key) |
| EUDR locked inside the platform | **EUDR-as-a-Service** standalone landing + paid API |
| No public stats | **Coffee Pulse** live dashboard, refreshed hourly |
| No public API | **`/api/v1/*`** with API keys, scopes, OpenAPI 3.1, signed webhooks |
| Polling for updates | **Server-Sent Events** stream — no Pusher/Redis needed |
| Origin producers stuck on the website | **WhatsApp click-to-chat** layer + **SMS bot** stub (HELP, LOTS, PRICE, RFQ commands) |
| No financing path for cooperatives | **Producer Financing** referral capture + admin queue + DFI partner directory |
| Static site, no install | **PWA**: installable, offline, push-ready |

**All of this runs on your existing cPanel.** Premium features (real AI, real SMS) are opt-in switches in your secrets file when you're ready to spend.

---

## Repo layout

```
.
├── README.md                 ← you are here
├── INSTALL.md                ← Phase 0 (security + SEO + PWA + indexes)
├── INSTALL_PHASE2.md         ← Phase 1+2+3 (API, Copilot, EUDR, real-time)
├── INSTALL_FREETIER.md       ← deploy with $0 ongoing cost
├── ANALYSIS.md               ← deep audit
├── ROADMAP.md                ← 90-day plan
├── SECURITY_AUDIT.md         ← 15 findings + fixes
├── SEO_AUDIT.md              ← page-by-page SEO playbook
├── DB_AUDIT.md               ← schema rationalization
├── QUICK_WINS.md             ← ship-this-week checklist
├── API_DOCS.md               ← Public API v1 reference
├── LICENSE                   ← MIT
├── .gitignore
├── .env.example              ← copy to /home/USER/private/ec-secrets.php
└── patches/
    ├── root/                 ← .htaccess, robots.txt, manifest, sw.js, offline.html
    ├── inc/                  ← config.php, _security helpers, _mail_queue, _messaging
    ├── api/
    │   ├── v1/               ← Public API: lots, offers, suppliers, trust, intelligence,
    │   │                        copilot, eudr, webhooks, openapi
    │   ├── sse/              ← Server-Sent Events streams
    │   └── admin/            ← API key issuance, financing leads admin
    ├── cron/                 ← pulse_recompute, mail_worker, saved_search_matcher, webhook_retry
    ├── public/               ← new index.html, pricing, coffee-pulse, eudr-service,
    │                            api-developers, financing
    ├── admin/                ← financing-leads admin queue
    ├── js/                   ← ec-pwa, ec-analytics, ec-copilot, ec-trust-score, ec-whatsapp
    ├── css/                  ← ec-improvements.css
    └── sql/                  ← 4 idempotent migrations (indexes, trust score,
                                  phase1 schema, phase2b whatsapp+financing)
```

---

## Quick start (5 minutes)

```bash
# 1. Clone or upload to cPanel
cd ~ && git clone https://github.com/<your-org>/equity-coffee-upgrade.git

# 2. Move secrets out of the web root
cp equity-coffee-upgrade/.env.example /home/$USER/private/ec-secrets.php
nano /home/$USER/private/ec-secrets.php   # fill DB_HOST/NAME/USER/PASS

# 3. Apply schema (in order)
mysql $DB_NAME < equity-coffee-upgrade/patches/sql/2026_indexes.sql
mysql $DB_NAME < equity-coffee-upgrade/patches/sql/2026_trust_score.sql
mysql $DB_NAME < equity-coffee-upgrade/patches/sql/2026_phase1_schema.sql
mysql $DB_NAME < equity-coffee-upgrade/patches/sql/2026_phase2b_whatsapp_financing.sql

# 4. Drop the patches into public_html
#    See INSTALL_FREETIER.md for the exact rsync/cp commands.

# 5. Add 5 cron jobs (one-time, in cPanel UI)
#    See INSTALL_FREETIER.md § Step 6.
```

Then visit:

- `https://equitycoffee.coffee/` — new home (single hero + AI Copilot + 3 role cards)
- `https://equitycoffee.coffee/coffee-pulse.html` — public live stats
- `https://equitycoffee.coffee/financing.html` — producer financing referral form
- `https://equitycoffee.coffee/eudr-service.html` — EUDR-as-a-Service marketing
- `https://equitycoffee.coffee/api-developers.html` — developer portal
- `https://equitycoffee.coffee/api/v1/trust-score` — Open Trust Standard methodology
- `https://equitycoffee.coffee/api/v1/openapi.json` — full API spec

---

## Cost

| Mode | Monthly cost |
|---|---|
| Free tier (this is the default) | **$0** |
| + AI Deal Copilot via OpenAI gpt-5.2 | ~$50 |
| + Resend email fallback | $0 (free 3k emails) |
| + Twilio SMS bot | pay-per-message |
| + PostHog analytics (self-host) | $0 |

Default deploy with everything visible runs entirely on cPanel for **$0/mo**. Toggle premium capabilities by adding constants to your secrets file later.

---

## Security model

- Secrets live **outside** `public_html` in `/home/$USER/private/ec-secrets.php`. Web root has *no* fallback credentials.
- Every write endpoint requires CSRF token + same-origin check + rate-limit.
- API keys hashed with SHA-256; raw key shown once at issuance.
- Webhook payloads HMAC-SHA256 signed.
- Uploads folder denies PHP execution + restricts to safe MIME types.
- CSP, HSTS, X-Frame-Options, Referrer-Policy, Permissions-Policy all set in root `.htaccess`.

See `SECURITY_AUDIT.md` for the full set of findings and remediations.

---

## Public API

```bash
# Free, no auth — Open Trust Standard
curl https://equitycoffee.coffee/api/v1/trust-score

# Free keyword search (works without OpenAI key)
curl -X POST https://equitycoffee.coffee/api/copilot_search.php \
  -H 'Content-Type: application/json' \
  -H 'Origin: https://equitycoffee.coffee' \
  --data '{"query":"Ethiopian washed 84+"}'

# Authenticated — list lots
curl https://equitycoffee.coffee/api/v1/lots?origin=Ethiopia&min_score=84 \
  -H "Authorization: Bearer ec_live_…"
```

Full reference: [`API_DOCS.md`](API_DOCS.md). OpenAPI spec at `/api/v1/openapi.json`.

---

## Contributing

Pull requests welcome — schema migrations should be idempotent (`IF NOT EXISTS`), PHP files must pass `php -l`, and any new external integration must degrade gracefully when its config is missing.

---

## License

MIT — see [LICENSE](LICENSE). The **Open Trust Score methodology** (`/api/v1/trust-score`) is published separately under **CC BY 4.0** so the coffee industry can adopt one standard.

— Built for Equity Coffee · January 2026
