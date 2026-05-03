# Equity Coffee — 90-Day Roadmap to "Top Ecosystem"

Effort scale: **S** = ≤ 1 dev-day · **M** = 2–5 days · **L** = 1–3 weeks · **XL** = 1–2 months.  
Impact scale: **🔥🔥🔥** = makes/breaks · **🔥🔥** = strong moat · **🔥** = polish.

---

## Phase 0 — Stop the bleeding (this week)

| # | Task | Effort | Impact | Owner |
|---|---|---|---|---|
| 0.1 | Rotate DB password; remove fallback creds from `inc/config.php` | S | 🔥🔥🔥 | Backend |
| 0.2 | Apply `patches/root/.htaccess` (security headers, deny dotfiles, deny `*.bak`/`*.sql`/`*.txt`) | S | 🔥🔥🔥 | DevOps |
| 0.3 | Apply `patches/api/_security.php` (rate limit + CSRF helpers) and wire into top-10 write endpoints | M | 🔥🔥🔥 | Backend |
| 0.4 | Add `robots.txt` + dynamic `sitemap.php` (lots + offers + suppliers) | S | 🔥🔥 | Backend |
| 0.5 | Add PWA manifest + service worker (`patches/root/manifest.webmanifest`, `sw.js`) | S | 🔥🔥 | Frontend |
| 0.6 | Self-host Outfit + Manrope; preload critical fonts; subset FontAwesome | S | 🔥 | Frontend |
| 0.7 | Index audit on `ec_offers`, `ec_lots`, `ec_messages`, `ec_deals`, `ec_audit_log` (`patches/sql/2026_indexes.sql`) | S | 🔥🔥 | DBA |
| 0.8 | Move `db/`, `sql/`, `*.bak`, `README_*.txt`, `LOT_TRANSFER_*` out of `public_html` | S | 🔥🔥🔥 | DevOps |
| 0.9 | Install PostHog (self-hosted) + add `ec-analytics.js` global event taxonomy | S | 🔥🔥 | Frontend |

**Outcome:** Security posture acceptable, Lighthouse perf > 70, organic discoverability unblocked, every change measurable.

---

## Phase 1 — Consolidation (weeks 2–3)

| # | Task | Effort | Impact |
|---|---|---|---|
| 1.1 | Collapse home page from 8 hero sections → 3 (one hero, one trade-flow, one role-card row). Move donations/premium upsell to `/support` and `/pricing`. | M | 🔥🔥 |
| 1.2 | Consolidate `/premium`, `/upgrade`, `/subscriptions/plans`, `/billing` → single `/pricing` page with 3 tiers (Free / Pro / Enterprise). | M | 🔥🔥 |
| 1.3 | Pretty URLs: `lot.html?id=42` → `/lot/yirgacheffe-g1-2026-q1-42`. mod_rewrite + 301 from old. | M | 🔥🔥 |
| 1.4 | Schema.org `Product` + `Offer` JSON-LD on every lot/offer page (server-rendered). | S | 🔥🔥🔥 |
| 1.5 | Add `hreflang="en"` and `hreflang="ar"` everywhere. | S | 🔥 |
| 1.6 | Compute and surface **Trust Score 0–100** on every supplier card, profile, lot page. SQL view in `patches/sql/2026_trust_score.sql`. | M | 🔥🔥🔥 |
| 1.7 | Producer dashboard reduction: 24 menu items → 5 ("Sell", "Get paid", "Documents", "Reputation", "Tools"). | M | 🔥🔥 |
| 1.8 | Marketplace: add filter chips (Origin, Process, Score 80+/85+/87+, Cert, Available now, Sample available). | M | 🔥🔥 |
| 1.9 | Server-side guard on every `*/dashboard*.html` (today many are unguarded HTML). | M | 🔥🔥🔥 |
| 1.10 | Email queue: add SES/Resend secondary, retry on `ec_mail_log`. | S | 🔥 |

---

## Phase 2 — Differentiators (weeks 4–6)

| # | Task | Effort | Impact |
|---|---|---|---|
| 2.1 | **PWA + Push notifications** (price drop, new RFQ matching my saved search, EUDR doc expiring, escrow released). | M | 🔥🔥🔥 |
| 2.2 | **Public API v1** with API keys + scopes. Endpoints: `/api/v1/lots`, `/offers`, `/suppliers`, `/trust-score`, webhooks for `deal.*`, `lot.*`, `offer.*`. | L | 🔥🔥🔥 |
| 2.3 | **Real-time deal room** — Pusher/Ably/Mercure on `ec_messages`, `ec_offer_messages`, `ec_deal_events`. Replaces polling. | M | 🔥🔥 |
| 2.4 | **Saved searches + AI-matched RFQ inbox** for buyers and producers. (Use `ec_marketplace_leads` + similarity on origin/process/score). | M | 🔥🔥 |
| 2.5 | **WhatsApp / SMS bot for producers** (Twilio): respond to RFQ, see offers, get payment status, by SMS. Origin gold. | L | 🔥🔥🔥 |
| 2.6 | Custom mini-icon set replacing 12 most-used FA icons. | S | 🔥 |
| 2.7 | Commissioned origin photography (3–5 hero images). | S | 🔥 |
| 2.8 | Server-rendered marketplace HTML (escape from JS-only render → SEO). | M | 🔥🔥🔥 |
| 2.9 | A/B engine on home (PostHog feature flags). | S | 🔥 |
| 2.10 | Schema cleanup: drop legacy non-`ec_` tables; one audit log. | M | 🔥 |

---

## Phase 3 — Ecosystem moves (weeks 7–12)

| # | Task | Effort | Impact |
|---|---|---|---|
| 3.1 | **EUDR-as-a-Service** — productize the dossier flow as a stand-alone paid module. Pricing: $49/lot or $499/mo unlimited. | L | 🔥🔥🔥 |
| 3.2 | **Embedded escrow** for off-platform deals (charge 0.5–1% on settlement only). Stripe Connect or local equivalent. | XL | 🔥🔥🔥 |
| 3.3 | **Coffee Intelligence subscription** — weekly origin index PDF + API. $99/mo. | L | 🔥🔥 |
| 3.4 | **AI deal copilot** — "find me an 84+ washed Ethiopian SHB at <$X FOB available before March." Use OpenAI gpt-5.2 + your offers/lots vector index. | L | 🔥🔥🔥 |
| 3.5 | **Producer financing referral** — DFI / fintech partner; underwrite against verified `ec_contracts`. Take 1% origination. | XL | 🔥🔥🔥 |
| 3.6 | **Open Trust Score** — publish methodology + accept CSCB / CQI / SCA scores via API. Become the de facto standard. | L | 🔥🔥🔥 |
| 3.7 | **Live RFQ Fridays** virtual events using `ec_events`. | M | 🔥 |
| 3.8 | **Mobile app shell** (Capacitor wrapping the PWA) for App Store + Play presence. | M | 🔥🔥 |
| 3.9 | **Marketplace verticals**: launch dedicated landings for "specialty/Q-grade", "EUDR-ready", "organic certified", "decaf". Each = an SEO highway. | M | 🔥🔥 |
| 3.10 | **Public stats page** ("Coffee Pulse"): kg traded YTD, origins represented, avg deal size. Free PR. | S | 🔥🔥 |

---

## Bets / experiments to consider (post-90 days)

- Tokenized lot ownership (skip unless legally cleared in target geos).
- Carbon-credit linkage: every EUDR-verified lot earns offsets, sold to roasters.
- White-label storefronts for cooperatives ($299/mo).
- AI cup-tasting score from sample images / aroma profiles (research project).

---

## Resourcing rough-cut

A team of **2 backend (PHP), 1 frontend, 0.5 designer, 0.5 PM** can deliver Phases 0–2 in 6 weeks. Phase 3 needs +1 ML engineer and a partnerships lead.

If staying solo / small: do **Phase 0 + 1.4 + 1.6 + 2.1 + 3.4** only — those five items alone create 80% of the ecosystem-leader perception.
