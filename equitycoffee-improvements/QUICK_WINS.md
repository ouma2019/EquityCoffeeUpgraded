# Equity Coffee — Quick Wins (Ship This Week)

10 changes a single developer can apply in 1–3 days that materially move security, SEO, perf, and conversion.

---

## 1 · Rotate DB password & remove credential fallback (15 min)
- Log into cPanel → MySQL → change password.
- Update real `inc/config.local.php` (outside web root if possible).
- Replace `inc/config.php` with `patches/inc/config.php` (no fallback).

## 2 · Drop the `.htaccess` security pack (10 min)
- Replace root `.htaccess` with `patches/root/.htaccess`.
- Drop `patches/root/uploads.htaccess` into `uploads/.htaccess`.
- Verify with the curl checks at the bottom of `SECURITY_AUDIT.md`.

## 3 · Remove dev artifacts from web root (5 min)
```bash
cd public_html
mkdir -p ../private/changelog
mv README_*.txt FINAL_*.txt LOT_TRANSFER_*.txt OFFER_WORKFLOW_*.txt PRACTICAL_*.sql PREMIUM_*.sql ../private/changelog/
mv db sql ../private/changelog/   # if not used at runtime
find . -name '*.bak' -exec mv {} ../private/changelog/ \;
```

## 4 · Add `robots.txt` + `sitemap.php` (30 min)
- Drop `patches/root/robots.txt` at web root.
- Drop `patches/api/sitemap.php` and link from `robots.txt` (`Sitemap: https://equitycoffee.coffee/api/sitemap.php`).
- Submit to Google Search Console + Bing Webmaster Tools.

## 5 · Install PWA manifest + service worker (1 hour)
- Drop `patches/root/manifest.webmanifest`, `patches/root/sw.js`.
- Add to **every** `<head>` (or to `partials/head.php`):
  ```html
  <link rel="manifest" href="/manifest.webmanifest">
  <meta name="theme-color" content="#3E2723">
  <link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
  <script>if('serviceWorker' in navigator){window.addEventListener('load',()=>navigator.serviceWorker.register('/sw.js'))}</script>
  ```
- Now installable to home screen, offline-capable for read-only views, push-ready.

## 6 · Self-host fonts + preload (45 min)
Download Outfit and Manrope woff2 from `gwfh.mranftl.com/fonts`, drop in `/assets/fonts/`, replace the Google Fonts `<link>` with:
```html
<link rel="preload" href="/assets/fonts/outfit-700.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/manrope-500.woff2" as="font" type="font/woff2" crossorigin>
<style>
  @font-face{font-family:'Outfit';src:url('/assets/fonts/outfit-700.woff2') format('woff2');font-weight:700;font-display:swap}
  @font-face{font-family:'Manrope';src:url('/assets/fonts/manrope-500.woff2') format('woff2');font-weight:500;font-display:swap}
</style>
```
Drop ~250 ms TTI immediately.

## 7 · Fix the home `<title>` and add canonical (5 min)
```html
<title>Equity Coffee — Buy & Sell Verified Specialty Coffee Globally</title>
<meta name="description" content="The trade layer for specialty coffee. Discover verified lots, RFQs, EUDR-ready documentation, and fair-trade direct sourcing across 30+ origins.">
<link rel="canonical" href="https://equitycoffee.coffee/">
```
Same pattern → top 20 pages in `SEO_AUDIT.md`.

## 8 · Add JSON-LD `Product` to lot template (1 hour)
Drop the snippet from `SEO_AUDIT.md` § S-07 into `lot.html` populated from your existing PHP fetch. Equity Coffee will start showing up in Google Shopping / Google product results within 2–4 weeks.

## 9 · Drop indexes (30 min, off-peak)
```bash
mysql -u $DB_USER -p $DB_NAME < patches/sql/2026_indexes.sql
```
Run during a low-traffic window. Watch a couple slow queries flip to instant.

## 10 · Install PostHog (free, self-hosted, 1 hour)
1. `docker run -d --name posthog -p 8000:8000 posthog/posthog:latest` on a small VPS, OR sign up free tier at posthog.com.
2. Drop `patches/js/ec-analytics.js` into `<head>` of every page.
3. Define your event taxonomy:
   - `home.cta.clicked` `{role}`
   - `marketplace.filter.applied` `{filters}`
   - `lot.viewed` `{lot_id, origin, score}`
   - `rfq.submitted` `{lot_id}`
   - `sample.requested` `{lot_id}`
   - `signup.completed` `{role}`
   - `deal.created` `{deal_id, value}`
   - `escrow.released` `{deal_id, value}`
4. Build a single dashboard: signups, role, time-to-first-deal, marketplace conversion, top origins viewed.

You'll be making decisions with data by Monday.

---

## Bonus (pick 2 of 3)

- **B1 · WhatsApp Click-to-Chat on lot pages** (15 min). Add a `wa.me` link with a pre-filled "Hi, I'm interested in <lot title>" message. Conversion lift is enormous in coffee origins.
- **B2 · Floating "Talk to our team" CTA** (20 min). Already have one on home; extend across marketplace + supplier profiles.
- **B3 · Saved-search email digest** (3 hours). Re-uses `ec_marketplace_leads` + `weekly_digest.php`. Buyers love this; massively improves D30 retention.

---

## Sanity checklist after deploy

```bash
# Should each return 200 OK
curl -I https://equitycoffee.coffee/robots.txt
curl -I https://equitycoffee.coffee/manifest.webmanifest
curl -I https://equitycoffee.coffee/sw.js
curl -I https://equitycoffee.coffee/api/sitemap.php

# Should return 403 / 404
curl -I https://equitycoffee.coffee/README_PUBLISH_FIX.txt
curl -I https://equitycoffee.coffee/inc/config.local.php
curl -I https://equitycoffee.coffee/db/2026_02_11_premium_plans_grouped.sql

# Headers present
curl -I https://equitycoffee.coffee/ | grep -iE 'strict-transport|content-security|x-frame|referrer'

# Lighthouse score (mobile)
npx lighthouse https://equitycoffee.coffee --form-factor=mobile --quiet --view
```

If all green, you've shipped a week of work. Move on to Phase 1.
