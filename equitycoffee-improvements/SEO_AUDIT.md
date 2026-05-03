# Equity Coffee — SEO Audit & Playbook

Top-of-funnel for a B2B marketplace = SEO. Right now Google sees a homepage and ~325 unlinked HTML files with thin metadata. Below is the page-by-page fix plan.

---

## Site-wide fixes (do once, applies to everything)

### S-01 · Add `robots.txt` (root)
See `patches/root/robots.txt`. Allow `/`, disallow `/admin/`, `/api/`, `/cron/`, `/uploads/private/`, `/billing/`, `/invoices/`, point to sitemap.

### S-02 · Dynamic sitemap
`patches/api/sitemap.php` emits an XML index pointing at:
- `/sitemap-static.xml` — 78 marketing/info HTMLs.
- `/sitemap-lots.xml?page=N` — every published `ec_lots`.
- `/sitemap-offers.xml?page=N` — every published `ec_offers`.
- `/sitemap-suppliers.xml?page=N` — every public supplier storefront.
- `/sitemap-resources.xml` — blog posts.
Add to `robots.txt` and submit in Google Search Console + Bing Webmaster.

### S-03 · Canonical + hreflang on every page
Header snippet (`patches/inc/seo_head.php`):
```php
<link rel="canonical" href="https://equitycoffee.coffee<?= htmlspecialchars($canonicalPath) ?>">
<link rel="alternate" hreflang="en" href="https://equitycoffee.coffee<?= $canonicalPath ?>">
<link rel="alternate" hreflang="ar" href="https://equitycoffee.coffee/ar<?= $canonicalPath ?>">
<link rel="alternate" hreflang="x-default" href="https://equitycoffee.coffee<?= $canonicalPath ?>">
```

### S-04 · Pretty URLs (high-leverage)
`mod_rewrite` in `patches/root/.htaccess`:
```
RewriteEngine On
RewriteRule ^lot/([a-z0-9-]+)-(\d+)/?$ lot.html?slug=$1&id=$2 [L,QSA]
RewriteRule ^offer/([a-z0-9-]+)-(\d+)/?$ offer.html?slug=$1&id=$2 [L,QSA]
RewriteRule ^supplier/([a-z0-9-]+)/?$ suppliers/profile.html?slug=$1 [L,QSA]
RewriteRule ^resources/([a-z0-9-]+)/?$ resource-view.html?slug=$1 [L,QSA]
# 301 from old query-string URLs to new (do this conditionally to avoid loop)
```

### S-05 · Single shared `<head>` partial
The 78 root HTMLs ship 78 different `<head>` blocks → drift. Move to one server-rendered partial (`partials/head.php`) so canonical/OG/JSON-LD/preloads stay consistent.

### S-06 · Open Graph & Twitter for every page
Today only `index.html` has full OG. Each lot/offer/supplier needs:
- `og:title` = "Yirgacheffe G1 Natural · Verified Lot · Equity Coffee"
- `og:description` = first 160 chars of lot description
- `og:image` = `/og/lot/<id>.jpg` generated from a templated PNG (or Cloudinary on-the-fly)
- `og:type` = "product"
- `product:price:amount`, `product:price:currency`

### S-07 · Structured data (this is the SEO unlock)
On `lot.html`:
```json
{
  "@context": "https://schema.org",
  "@type": "Product",
  "name": "Yirgacheffe G1 Natural — 60kg GrainPro",
  "image": ["https://equitycoffee.coffee/lots/{id}/cover.jpg"],
  "description": "...",
  "brand": { "@type": "Organization", "name": "Equity Coffee" },
  "offers": {
    "@type": "Offer",
    "priceCurrency": "USD",
    "price": "5.40",
    "priceValidUntil": "2026-06-30",
    "availability": "https://schema.org/InStock",
    "seller": { "@type": "Organization", "name": "<supplier_name>" }
  },
  "additionalProperty": [
    {"@type": "PropertyValue", "name": "Origin", "value": "Yirgacheffe, Ethiopia"},
    {"@type": "PropertyValue", "name": "Process", "value": "Natural"},
    {"@type": "PropertyValue", "name": "Score", "value": "86"},
    {"@type": "PropertyValue", "name": "EUDR", "value": "Compliant"}
  ]
}
```
On `offer.html` use the same with `Offer` type. On supplier profile use `Organization` + `aggregateRating` (if you have buyer reviews).

### S-08 · Title / meta tag rewrite for top 20 pages

| Page | Bad (today) | Good |
|---|---|---|
| `index.html` | `Equity Coffee  The Trade Layer for Coffee` | `Equity Coffee — Buy & Sell Verified Specialty Coffee Globally` |
| `marketplace.html` | varies | `Live Specialty Coffee Marketplace · Lots, Offers & RFQs · Equity Coffee` |
| `marketplace-lots.html` | varies | `Verified Coffee Lots — Origin · Score · Certification · Equity Coffee` |
| `lot.html` | "Lot — Equity Coffee" | `<varietal> <process> · <origin> · <score> · 60 kg GrainPro · Equity Coffee` |
| `offer.html` | varies | `<lot summary> Offer · <price>/lb FOB · <port> · Equity Coffee` |
| `partners.html` | varies | `Coffee Trade Partners — Logistics, Labs, Finance, Equipment · Equity Coffee` |
| `infrastructure.html` | varies | `How Coffee Trade Works on Equity Coffee — Lot to Settlement` |
| `coffee-intelligence.html` | varies | `Specialty Coffee Market Intelligence — Origin Prices, Demand, Trends` |
| `impact.html` | varies | `Why Equity Coffee — Fair Trade Outcomes for Producers` |

### S-09 · Internal linking discipline

Today each role dashboard is an island. Create three navigation hubs that **public** crawlers can follow:
- `/origins/<country>` → list of lots from that origin (auto-generated index pages from `ec_lots` GROUP BY origin_country).
- `/varietals/<varietal>` → SL28, Geisha, Bourbon, Typica, etc.
- `/processes/<process>` → washed, natural, honey, anaerobic, experimental.

Each = an SEO highway. Internally link from every lot card.

### S-10 · Page speed / Core Web Vitals

| Metric | Today (estimate) | Target |
|---|---|---|
| LCP | 3.5–4.5 s | < 2.0 s |
| INP | unknown | < 200 ms |
| CLS | likely > 0.15 | < 0.05 |

Quick wins (in patch pack):
- Self-host fonts + `preload`.
- Defer FontAwesome, switch to subset (only the ~30 icons you actually use).
- Lazy-load below-fold images (`loading="lazy" decoding="async"`).
- Inline only critical CSS, defer the rest.
- Gzip + Brotli via `.htaccess`.
- HTTP/2 push or 103 Early Hints (cPanel may not support 103; HTTP/2 is usually on).

### S-11 · Mobile UX as a ranking signal

Run Lighthouse mobile on these and fix all "Failed" items:
- `/`
- `/marketplace.html`
- `/lot.html?id=...`
- `/login.html`
- `/farmer/dashboard-farmer.html`

Target ≥ 90 on Performance, ≥ 100 on Accessibility (you're close — just need alt text + landmarks).

### S-12 · Content moats (the highest ROI work)

Build out evergreen authority pages — this is *the* B2B SEO playbook:

1. **"State of Specialty Coffee 2026"** — annual report, gated PDF for emails.
2. **"EUDR Compliance Guide for Coffee Importers"** — 4,000-word definitive guide. *You are uniquely qualified to write this* and competitors aren't ranking for it yet.
3. **"How to Source Direct-Trade Coffee from Ethiopia / Colombia / Honduras"** — one per origin.
4. **Origin Spotlights** — interview a producer monthly with photos, lot story, video.
5. **Glossary**: 200 coffee-trade terms (FOB, FOR, EXW, parchment, GrainPro, cascade, etc.) — each = a long-tail page.

A single "EUDR" guide alone could rank top-3 globally and convert the highest-intent buyers. **Do this.**

---

## Page-by-page priority rewrite list

Top-10 pages to rewrite with new title/meta/JSON-LD/H1/internal links:

1. `index.html`
2. `marketplace.html`
3. `marketplace-lots.html`
4. `lot.html` *(template — every lot inherits)*
5. `offer.html`
6. `suppliers/profile.html` *(template)*
7. `partners.html`
8. `infrastructure.html`
9. `about.html`
10. `coffee-intelligence.html`

Then create:
11. `/origins/ethiopia/`
12. `/origins/colombia/`
13. `/origins/brazil/`
14. `/origins/kenya/`
15. `/origins/honduras/`
16. `/varietals/geisha/`
17. `/processes/natural/`
18. `/eudr-compliance-guide/`
19. `/glossary/`
20. `/state-of-specialty-coffee-2026/`

---

## Tracking

Set up in Google Search Console:
- All 4 properties (apex, www, http, https).
- Submit sitemap.
- Inspect-and-request-indexing on the top 10.

Key reports to monitor weekly:
- Total impressions, average position, CTR.
- Pages with traffic month-over-month.
- 404s & soft-404s.
- Core Web Vitals.

KPI targets — 90 days:

| Metric | Today | Target |
|---|---|---|
| Indexed pages | < 100 | > 500 |
| Avg. position (top-100 keywords) | unknown | < 25 |
| Organic sessions / mo | unknown | 5x baseline |
| Branded vs non-branded queries | mostly branded | 60% non-branded |
