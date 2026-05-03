# Changelog

All notable changes to this project will be documented in this file. Format
follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project
adheres to [Semantic Versioning](https://semver.org/).

## [2.0.0] — 2026-01

### Added
- **Public API v1** at `/api/v1/*` with API-key auth, scopes, plan-aware rate limiting,
  and an OpenAPI 3.1 spec at `/api/v1/openapi.json`.
- **Open Trust Score** — 0–100 supplier rating with public methodology endpoint
  (`/api/v1/trust-score`, CC BY 4.0).
- **AI Deal Copilot** — `/api/v1/copilot/{search,match}` (gpt-5.2). Falls back to
  free keyword search (`/api/copilot_search.php`) when no `OPENAI_API_KEY` set.
- **EUDR-as-a-Service** — `/api/v1/eudr/dossier` create/get + `/eudr-service.html` landing.
- **Coffee Pulse** — public stats dashboard at `/coffee-pulse.html` powered by
  `/api/pulse_stats.php` (cached in `ec_pulse_stats`, refreshed hourly by cron).
- **Webhooks** — HMAC-signed delivery, exponential-backoff retry up to 24 h.
- **Server-Sent Events** — `/api/sse/notifications.php` (no Pusher / Redis required).
- **WhatsApp click-to-chat** — `/api/whatsapp_link.php` + `js/ec-whatsapp.js` widget.
- **SMS bot** — `/api/sms_inbound.php` with HELP/LOTS/PRICE/RFQ/PROFILE/STOP commands.
  Default driver `log` works free; switch to Twilio etc. by setting `EC_SMS_DRIVER`.
- **Producer Financing** — `/financing.html` capture form, `/api/financing_lead.php`
  endpoint, `/admin/financing-leads.html` review queue, `ec_financing_partners` directory.
- **PWA** — `manifest.webmanifest`, `sw.js`, `offline.html`, install prompt, push subscribe.
- **Pricing page** — single `/pricing.html` consolidating Free / Pro / Enterprise.
- **Developer portal** — `/api-developers.html`.
- **Saved searches + email digest** matcher (`cron/saved_search_matcher.php`).
- **Email queue** with Zoho SMTP primary + optional Resend fallback (`cron/mail_worker.php`).
- **PostHog analytics** taxonomy (`js/ec-analytics.js`) — self-host or free tier.
- 4 idempotent SQL migrations adding `ec_api_keys`, `ec_webhooks`,
  `ec_webhook_deliveries`, `ec_saved_searches`, `ec_push_subscriptions`,
  `ec_mail_queue`, `ec_copilot_queries`, `ec_eudr_dossiers`, `ec_plans`,
  `ec_share_codes`, `ec_pulse_stats`, `ec_messaging_log`, `ec_whatsapp_clicks`,
  `ec_financing_leads`, `ec_financing_events`, `ec_financing_partners`.

### Changed
- Home page collapsed from 8 stacked hero sections to 3 (single hero +
  AI Copilot + 3-role grid).
- Secrets loaded from `/home/$USER/private/ec-secrets.php` (outside web root) — no
  fallback credentials anywhere in the codebase.

### Security
- Hardcoded DB password fallback removed from `inc/config.php`.
- Root `.htaccess` adds CSP, HSTS, X-Frame-Options, Referrer-Policy,
  Permissions-Policy. Denies `*.bak`, `*.sql`, `*.txt`, `README*`, dotfiles.
- `uploads/.htaccess` disables PHP execution and restricts MIME types.
- New `api/_security.php` adds CSRF + token-bucket rate limiter + idempotency.

## [1.0.0] — 2026-01 (Phase 0)

### Added
- Initial security + SEO + PWA + indexes + trust-score schema patch pack.
- `robots.txt`, dynamic `sitemap.xml`, `manifest.webmanifest`, `sw.js`, `offline.html`.
- `ec-improvements.css`, `ec-pwa.js`, `ec-analytics.js`.
- 25 hot-path indexes, fulltext indexes, trust-score stored procedure.
