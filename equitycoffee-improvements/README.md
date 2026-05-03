# Equity Coffee — Improvement Pack

> Goal: take Equity Coffee from "deeply-built B2B coffee marketplace" to **the** category-leading coffee trade ecosystem.

**What you have here:**

| File | Purpose |
|---|---|
| **`ANALYSIS.md`** | Deep audit of the platform — what's strong, what's blocking, what to do |
| **`ROADMAP.md`** | Prioritized 90-day plan (Phase 0–3) with effort + impact ratings |
| **`SECURITY_AUDIT.md`** | 15 findings, P0–P2, with concrete fixes |
| **`SEO_AUDIT.md`** | Site-wide + page-by-page SEO playbook + content moats |
| **`DB_AUDIT.md`** | Schema rationalization, index plan, trust-score model, partitioning |
| **`QUICK_WINS.md`** | 10 changes one developer can ship this week |
| **`INSTALL.md`** | How to apply the patch pack, with rollback notes |
| **`patches/`** | Drop-in files for cPanel `public_html`: <br>· `root/.htaccess` (security headers, pretty URLs, caching) <br>· `root/uploads.htaccess` (no-PHP-in-uploads) <br>· `root/robots.txt` <br>· `root/manifest.webmanifest` (PWA) <br>· `root/sw.js` (offline + push-ready service worker) <br>· `root/offline.html` <br>· `inc/config.php` (no-fallback secrets loader) <br>· `inc/seo_head.php` (shared SEO `<head>` partial) <br>· `api/_security.php` (CSRF + rate limit + idempotency helpers) <br>· `api/sitemap.php` (dynamic sitemap index) <br>· `js/ec-analytics.js` (PostHog event taxonomy) <br>· `js/ec-pwa.js` (SW reg, install prompt, push) <br>· `css/ec-improvements.css` (a11y, trust-badge, dark mode polish) <br>· `sql/2026_indexes.sql` (performance indexes) <br>· `sql/2026_trust_score.sql` (trust-score table + procedure) |

---

## Where to start

1. Skim **`ANALYSIS.md`** — get the lay of the land (10 min read).
2. Open **`QUICK_WINS.md`** — pick 5 you can ship this week.
3. Follow **`INSTALL.md`** to apply the patches.
4. After Phase 0 ships, work through **`ROADMAP.md`** Phases 1 → 3.

---

## Top 10 ecosystem moves (the headline)

1. **Trust Score** on every supplier (you have the data; almost nobody else does).
2. **Public API + Webhooks** — make Equity Coffee the integration backbone of coffee.
3. **Embedded escrow** on off-platform deals — instant 2-3x addressable market.
4. **EUDR-as-a-Service** — your dossier flow as a stand-alone paid product.
5. **Coffee Intelligence subscription** — weekly origin index PDF + API ($99/mo).
6. **AI deal copilot** — natural-language sourcing on top of your offer/lot data.
7. **Producer financing referral** — DFI partner; 1% origination on verified contracts.
8. **PWA + push** — installable mobile app for low-bandwidth origins (this pack ships it).
9. **WhatsApp/SMS bot** — let producers respond to RFQs without logging in.
10. **Open Trust Score standard** — publish methodology, become *the* rating standard.

---

## The honest TL;DR

Equity Coffee already has a rare amount of infrastructure for a coffee marketplace —
**240 tables of real trade plumbing** (lots, offers, contracts, escrow, EUDR, disputes,
logistics, evaluations, billing, ledger). The bottleneck to "top ecosystem" isn't
features; it's:

- 🔒 **Security debt** (rotate creds, ship .htaccess pack — *today*)
- 🔍 **Discoverability** (no robots/sitemap/structured-data — leaving 80% of organic on the table)
- ⚡ **Performance & polish** (100 KB single-page HTML files, no PWA, no analytics)
- 🧹 **Schema drift** (5 overlapping log tables, two naming schemes)
- 🛤️ **Product narrative scattered** (premium pricing across 4 URLs, home doing 8 jobs)

This pack closes the first three gaps in 1 week of work. The roadmap closes the rest in 90 days.

— Built for Equity Coffee in Jan 2026.
