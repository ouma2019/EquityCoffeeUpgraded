# Equity Coffee — Platform Analysis

**Audit date:** Jan 2026  
**Scope:** `public_html/` (1,227 files), `equiqvhk_equitycoffee.sql` (240 tables, 97 seed insert sets)  
**Stack observed:** PHP (vanilla, ~624 files), HTML (~326 pages), MySQL, vanilla JS/CSS, FontAwesome 6, Outfit + Manrope fonts, jsPDF, html2pdf, FA CDN. No build system / SPA framework.  
**Mission as stated:** *"Find the market. Find the coffee. Globally."* — multi-sided B2B coffee trade platform connecting Farmers ↔ Traders ↔ Roasters ↔ Logistics ↔ Partners ↔ Evaluators ↔ Educators ↔ Admin.

---

## 1. What's strong (don't break this)

| Area | What works |
|---|---|
| **Product surface** | 9 clearly-defined personas with dedicated dashboards. Few competitors have this breadth. |
| **Trade primitives** | Lots, Offers, RFQs, Sample requests, Contracts (with versions, signatures, milestones), Deals, Disputes, Escrow, Invoices (with payments + sequences + ledger), Logistics (requests + routes + shipments), EUDR/DDS compliance, Evaluations. This is **a real trade OS**, not a directory site. |
| **Brand foundation** | Cohesive coffee-inspired palette (espresso/crema/cherry/sage), strong tagline, consistent use of CSS variables in `ec-design-system.css`, professional copy. |
| **Domain depth** | EUDR dossier flows, evaluator/educator separation, premium-role packages, supplier storefronts, dynamic pricing rules, broadcast system, audit log on critical entities. |
| **i18n awareness** | EN/AR multi-language and multi-currency mentioned in the home; `i18n.js` shipped. |
| **Compliance posture** | Audit logs, dispute evidence, contract signatures, EUDR specifically — most marketplaces ignore this entirely. |

---

## 2. Critical issues (fix in 7 days)

### 🚨 Security — blockers

1. **Hardcoded DB credentials in `inc/config.php` fallback**
   ```php
   if (!defined('DB_PASS')) define('DB_PASS', 'equitycoffee@2024');
   ```
   Even as fallback, this is in source control / shipped zips. **Rotate the DB password immediately** and remove the fallback. Move secrets to environment variables only (cPanel → `.env` outside `public_html`, or `/home/USER/inc/config.local.php`). Patch in `patches/inc/config.php`.
2. **No CSRF tokens visible** in posted forms / API write endpoints. With 573 API files, an XSS or any CSRF gap = mass account / contract takeover. See `patches/api/_security.php`.
3. **No rate limiting** on `auth.php`, `forgot-password`, `contact_supplier.php`, `public_offer_submit.php`, `_paypal_*`. Brute-force, scraping, spam are trivial. → Patch.
4. **Mixed file-level access control.** 326 raw `.html` files coexist with 624 `.php` files — page-level guards live only in PHP. Any `farmer/dashboard-farmer.html` not gated server-side is reachable by URL. Confirm every dashboard `*.html` either:
   - performs an immediate JS auth-check that redirects, **and**
   - depends on an API that re-validates the session/role server-side.
5. **`uploads/`** subfolders have `.htaccess` (good), but only some. Add a single root `uploads/.htaccess` with `php_flag engine off` + `Options -Indexes` and restrict by mime via `<FilesMatch>`. Patch included.
6. **`README_*.txt`, `*.bak`, `db/*.sql`** shipped to `public_html`. These are publicly fetchable. Move them out of the web root or block via `.htaccess`. Patch included.
7. **Two readme/SQL upgrade folders inside the web root** (`/db/`, `/sql/`). Block both.
8. **No CSP / security headers.** Add `Content-Security-Policy`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Strict-Transport-Security`. Patch in `patches/root/.htaccess`.
9. **PII exposure risk** in `ec_buyer_profiles`, `ec_companies`, `ec_marketplace_leads`. Confirm GDPR DSAR endpoints exist (export + delete). If not — high legal risk for an international platform.
10. **PayPal & Zoho keys** in `config/payment_private.php`, `config/zoho_mail.php` — confirm these are loaded **outside** the web root in production (the public zip suggests they may not be).

### 🚨 SEO — currently invisible to Google for the long tail

- **No `robots.txt`, no `sitemap.xml`** in the root. For a discovery platform, this is malpractice.
- Hero `<title>` is `"Equity Coffee  The Trade Layer for Coffee"` — double space + no value prop keywords. Loses CTR vs. competitors.
- No `canonical` tags, no `hreflang` (despite EN/AR support), no `lastmod` on listings.
- 326 static HTML files = 326 potential indexable pages, but many lack unique titles/descriptions, structured data (Product, Offer, Organization beyond root, BreadcrumbList).
- `marketplace-lots.html`, `lot.html`, `offer.html` are *the* money pages and almost certainly under-optimized. They should each render as **server-rendered Schema.org `Product` + `Offer`** with origin, screen, process, certifications, and OG image per lot.

### 🚨 Performance

- **`marketplace.html` = 164 KB**, `index.html` = 100 KB single file — both ship inline CSS + scripts.
- **No service worker, no asset hashing, no preloads** of `ec-design-system.css` (rendered by 78+ pages).
- FontAwesome full kit imported via CDN — ~70 KB on every page. Switch to **subset / icon-font kit**.
- Two font families × 4 weights = 8 web font files. Move to `font-display: swap` + self-host the woff2 to drop ~250 ms TTI.
- No image optimization pipeline. PNG hero/og at root. Convert to AVIF/WebP, serve via `<picture>`. Patch script included.
- No HTTP caching headers visible. `.htaccess` patch adds `Cache-Control: immutable` for `/assets/*`, `/css/*`, `/js/*`.

---

## 3. Architecture & code-debt issues (30-day fixes)

| # | Symptom | Impact | Recommendation |
|---|---|---|---|
| 1 | **240 tables, 32 of which are `ec_*` versions of older ones (`audit_log` vs `ec_audit_log`, `blog_posts` vs `ec_blog_posts`).** | Confusing schema, drift, double-write bugs. | Migrate to `ec_*` everywhere, drop legacy. Inventory in `DB_AUDIT.md`. |
| 2 | **573 API files in one `/api` directory.** No versioning, no router. | Hard to evolve, no contract guarantees, easy to ship breakage. | Adopt `/api/v1/...` and a thin front-controller (`api/index.php`). Today every new feature spawns 5+ files. |
| 3 | **No build pipeline** — every page hand-edits inline `<style>` and `<script>`. | Same fix written 78 times. UX inconsistency. | Adopt **Vite + Tailwind** for the public site, or at minimum a single bundled `app.css` + `app.js` shared across all 326 HTMLs. |
| 4 | **Many `*.bak`, `v13_*`, `*-fixed.php`, `*-redirect.html`, `eudr_*` AND `eudr-*`** show duplication / hyphen-vs-underscore drift. | Search/replace bugs, broken canonical URLs. | Delete duplicates; choose one casing convention; add 301 redirects. |
| 5 | **`README_*.txt` files in the web root** describe internal patches. | Information leakage. | Move to `/private/` outside web root. |
| 6 | **No tests**, no CI, no staging gates visible. | Every release = cowboy deploy. | Add a minimal `tests/api/*.http` smoke set + a GitHub Action that runs them against a staging DB. |
| 7 | **Cron has only `weekly_digest.php`.** | Background work (price-update emails, EUDR expiry alerts, escrow auto-release, sample-request reminders, lead nurture, weekly market report) is missing. | Add `cron/` jobs and a job-log table. Big retention lever. |
| 8 | **`activity_logs` AND `ec_activity_logs` AND `ec_activity_feed` AND `audit_log` AND `ec_audit_log`.** | Five overlapping logs. | Consolidate into `ec_audit_log` (immutable) + `ec_activity_feed` (UI-facing). |
| 9 | **Email transport = Zoho only**, no fallback. | One outage = no transactional email = lost trades. | Add SES / Resend secondary, queue with retries (`ec_mail_log` exists already — just wire the queue). |
| 10 | **No real-time layer.** All flows are polled/refreshed. | Deal rooms, messages, marketplace pulse feel "static" vs Slack-grade competitors. | Add Pusher / Ably / Mercure for `ec_messages`, `ec_deal_events`, `ec_notifications`, `ec_offers` price updates. |

---

## 4. Product / UX — what stops "great" from becoming "industry-leading"

### 4.1 The home page is doing too many jobs

Currently the home page tries to be: marketing site, role landing, donation page, premium upsell, marketplace pulse, blog, partner directory, supplier onboarding pitch, trust-strip, EN/AR switcher. It's **100 KB, 2,853 lines, and 8 distinct hero-style sections.**

A top ecosystem home page does **three things in three screens**:

1. **One hero**, one promise, one CTA (split A/B per visitor type via `?role=` not by stacking sections).
2. **Live proof** — verified lots count, verified suppliers, deals closed last 30 days, total kg moved, regions live. *These exist in your DB but are not surfaced.*
3. **One credibility row** (logos / certifications / EUDR-ready badge) + a single "Talk to our team" footer.

Move the donation hero, premium upsell, and supplier upgrade narrative to dedicated pages. Re-link from home with one card each. **A/B targets to beat:** time-to-CTA, scroll depth, role-CTA click rate.

### 4.2 The marketplace is hidden behind a wall of pages

Buyers should land on **`/marketplace`** by default if they self-identify as buyers. Today it's a button among many. Use:
- `?role=buyer` cookie → auto-route returning visitors to the marketplace
- `/lot/<slug>` SEO-friendly URLs (currently `lot.html?id=123`)
- Filter chips for **Origin / Process / Score / Certification / Available now / Sample available**
- Public price-on-request workflow with one-click sample request — and *show* an estimated lead time (you have logistics routes data).

### 4.3 The trade flow is great — but invisible to first-time visitors

Surface a **"How a deal works"** interactive timeline on home (Discover → Sample → RFQ → Contract → Escrow → Ship → Settle → Review). You already have every entity in the DB.

### 4.4 Trust signals are scattered

Aggregate into **one trust score per supplier**:
- Verification level (KYC done?)
- On-time-shipment rate (you have `ec_logistics_shipments`)
- Dispute-loss rate (you have `ec_disputes`)
- Document completeness (you have `ec_documents`, `compliance_documents`)
- Sample-to-order conversion (derivable)
- Average response time (derivable from `ec_messages`)

Surface as a single `0–100` trust score on every supplier card. *This is the single biggest competitive moat available to you* and most competitors don't have the data to do it.

### 4.5 Producer (farmer) experience needs gravity

The farmer dashboard has 24+ pages — way too many. A producer doesn't need 24 menu items; they need:
1. "What's selling?" (price intelligence)
2. "Who wants my coffee?" (live RFQs filtered to my region)
3. "What's owed to me?" (payouts/escrow)
4. "What documents are due?" (EUDR/cert expiry)
5. "What's my reputation?" (trust score + buyer reviews)

Collapse the rest into "Tools" submenu. Add a Whatsapp/SMS bot that lets farmers respond to RFQs without logging in (huge for low-bandwidth origins).

### 4.6 The "premium" / subscription story is fragmented

I see `/premium/`, `/premium-logistics-request.html`, `/upgrade.html`, `/subscriptions/plans.php`, `/billing/`, `/platform-center.html`. **Pick one URL** (`/pricing`) and one page. Tier the value clearly:

| Tier | Free | Pro | Enterprise |
|---|---|---|---|
| Lots visible | 5 | unlimited | unlimited |
| Contact unlocks / mo | 3 | 50 | unlimited |
| Trust score | basic | full | full + API |
| EUDR dossier auto-build | – | ✓ | ✓ + custom forms |
| Logistics quotes | – | ✓ | ✓ + dedicated CSM |
| Reports & analytics | – | weekly | real-time + exports |
| Escrow fee | 1.5% | 1.0% | 0.5% |

Most B2B marketplaces lose money trying to monetize listings; **monetize trust, escrow %, and data**, not access.

---

## 5. Ecosystem moves (60–90 days) — what makes you the *category* leader

These are the moves that separate a marketplace from an *ecosystem*:

1. **Public API + Webhooks** — Let third-party tools (POS, ERP, accounting, QC software, roastery management like Cropster/Ikawa) integrate. Today every workflow is locked inside your UI.
2. **Embedded escrow product** for off-platform deals. Charge 0.5–1% just to *settle* trades that were sourced elsewhere. Doubles addressable market overnight.
3. **EUDR-as-a-Service.** You already have the dossier system. Spin it out as a paid sub-product traders can use even when buying outside Equity Coffee. Demand is enormous in 2026.
4. **Coffee Intelligence (data product).** You already have `coffee-intelligence.html` and the data: weekly origin price index, FOB benchmarks, top-traded varietals, buyer demand heatmap. Sell the API + a $99/mo PDF subscription. Roasters will buy.
5. **Producer financing layer** (lending against verified contracts). Partner with one DFI / fintech, take a referral cut. *Highest LTV use case in coffee* and underserved.
6. **Open trust-score** — publish the methodology, become the de facto rating standard. Pull CSCB, CQI, SCA scores in via API and unify.
7. **Mobile app (PWA-first, native later).** Producers in origin countries are mobile-first. Today the site is responsive but **not** installable. Manifest + SW + push = instant 30%+ engagement uplift.
8. **Network effects: referrals + reputation graph.** Sellers can endorse partners; partners can co-list services on lot pages; co-marketing budgets baked into pricing tiers.
9. **Live trade events** — virtual cuppings, origin tours, RFQ "happy hours" on Fridays. Use `ec_events` table — already exists.
10. **AI deal copilot.** With your data (offers, contracts, comms, evaluations) you can ship a sourcing copilot — "find me a 84+ washed Ethiopian SHB at <$X FOB available before March." This single feature would make every coverage write-up about you.

---

## 6. Branding & design polish

- **Pick one font system.** Home uses Outfit + Manrope; `landing.html` falls back to Inter; older pages use system stack. **Standardize on Outfit (display) + Manrope (body)** everywhere; remove Inter fallback to stop "AI-slop" feel.
- **Replace generic FA icons with a custom mini-icon set** for the 12 most-used concepts (lot, offer, contract, sample, escrow, EUDR, dispute, shipment, evaluator, trust, payment, message). 8–10 hours of design work; massively elevates polish.
- **Cursor + selection states** are default OS — add brand-tinted selection (`::selection { background: var(--ec-crema); color: var(--ec-espresso); }`) and a subtle custom hover for primary CTAs.
- **Dark mode** declared via `prefers-color-scheme` but visually untested. Audit every page.
- **Photography**: replace stock-feel hero with one strong commissioned origin photo (Yirgacheffe field at sunrise, hands sorting cherries). One image > ten gradients.
- **Microcopy**: replace "Become a supplier" with "Get your first buyer in 7 days." Replace "Browse offers" with "See live coffee priced today." Outcome-driven > feature-driven.

---

## 7. KPIs to set up before any of the above

| KPI | Today | Target (90 days) |
|---|---|---|
| Activation rate (signup → first lot OR first RFQ) | unknown | 35% |
| Time-to-first-deal | unknown | < 14 days |
| 30-day buyer retention | unknown | 45% |
| Verified supplier coverage (% with full KYC + 1 lot) | unknown | 60% |
| Dispute rate | unknown | < 1.5% of deals |
| LCP (home, marketplace) | likely > 3.5 s | < 2.0 s |
| Domain authority / indexed pages | unknown | +50 |
| Free → Pro conversion | unknown | 4–6% |
| Net revenue retention | unknown | > 110% |

If you don't have product analytics, **install PostHog (self-hostable, GDPR-friendly) before anything else.** Without it the rest is guesswork.

---

## 8. Verdict

Equity Coffee is a **rare, deeply-built B2B trade platform** masquerading as a coffee directory. The DB schema and feature list are 60-70% of the way to category leadership; the *front end, security posture, SEO, and polish* are the bottleneck.

The *fastest* path to "top ecosystem":

1. **Week 1:** Security + SEO + perf patch (this delivery pack).
2. **Week 2–3:** Consolidate marketplace pages, ship trust score, install PostHog.
3. **Week 4–6:** PWA + push, public API v1, EUDR-as-a-Service launch.
4. **Week 7–12:** AI deal copilot, producer financing pilot, coffee intelligence subscription.

Read next:
- `ROADMAP.md` — prioritized 90-day plan with effort estimates
- `SECURITY_AUDIT.md` — every issue + how to fix
- `SEO_AUDIT.md` — page-by-page SEO playbook
- `DB_AUDIT.md` — schema rationalization + indexes
- `QUICK_WINS.md` — what to ship this week
- `INSTALL.md` — how to apply the patch pack
