# Equity Coffee — Patch Pack Installation Guide

This pack contains drop-in security, SEO, performance, PWA, and DB improvements
that can be applied **without rewriting the application**. Apply in order;
each step is independent and can be rolled back.

---

## 0. Prerequisites

- cPanel / SSH access to the production server.
- Ability to take a DB dump (`mysqldump`) and a file backup of `public_html/`.
- Access to Google Search Console for the domain.
- 30 minutes for steps 1–5; 1 hour total for everything except DB indexes.

> **Always back up first**: `mysqldump $DB > backup-$(date +%F).sql && tar -czf html-$(date +%F).tgz public_html/`

---

## 1. Move secrets out of the web root (P0)

```bash
# On the server, sibling of public_html (NOT inside it):
mkdir -p /home/$USER/private
cat > /home/$USER/private/ec-secrets.php <<'PHP'
<?php
define('DB_HOST', 'localhost');
define('DB_NAME', 'equiqvhk_equitycoffee');
define('DB_USER', 'equiqvhk_robert');
define('DB_PASS', 'YOUR_NEW_ROTATED_PASSWORD');   // rotate in cPanel first!
PHP
chmod 600 /home/$USER/private/ec-secrets.php
```

Then replace `/public_html/inc/config.php` with `patches/inc/config.php`.

> Verify: hit `/api/_health.php` (or any API). If it loads → success.
> If it errors → secrets file path is wrong; check the candidates list in the new `config.php`.

---

## 2. Drop the security headers / .htaccess pack (P0)

```bash
cp patches/root/.htaccess          public_html/.htaccess        # back up the old one first
cp patches/root/uploads.htaccess   public_html/uploads/.htaccess
```

Verify with the curl checks at the bottom of `SECURITY_AUDIT.md`. If anything 500s,
roll back the root .htaccess (Apache module mismatch → comment any `<IfModule>` block
not available on cPanel).

---

## 3. Remove dev artifacts from the web root (P0)

```bash
cd public_html
mkdir -p ../private/changelog
mv README_*.txt FINAL_*.txt LOT_TRANSFER_*.txt OFFER_WORKFLOW_*.txt PRACTICAL_*.sql PREMIUM_*.sql ../private/changelog/ 2>/dev/null
mv db sql ../private/changelog/   # only if you don't load these at runtime
find . -type f -name '*.bak' -exec mv {} ../private/changelog/ \;
```

---

## 4. Wire CSRF + rate limiting into top write endpoints (P1)

Place `patches/api/_security.php` at `/public_html/api/_security.php`.

For each high-risk endpoint (start with these), add at the top:

```php
<?php
require_once __DIR__ . '/_security.php';
security_init();
csrf_require();   // omit on PayPal IPN — use idempotent() + signature check instead

// public flows: rate limit by IP
rate_limit('contact-supplier', 10, 60);          // contact_supplier.php
rate_limit('public-offer-submit', 10, 60);       // public_offer_submit.php
rate_limit('sample-request', 10, 60);            // sample_request_create.php
rate_limit('auth-login', 5, 60);                 // api/auth.php login branch
rate_limit('auth-login-hour', 30, 3600);
rate_limit('forgot-password', 3, 3600, $_POST['email'] ?? null);
```

Frontend: fetch CSRF token once per session and include in writes:

```js
const token = await fetch('/api/_security.php?token=1', {credentials:'include'})
  .then(r => r.json()).then(j => j.token);
fetch('/api/contact_supplier.php', {
  method: 'POST',
  credentials: 'include',
  headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
  body: JSON.stringify({ ... })
});
```

---

## 5. Sitemap + robots (30 min)

```bash
cp patches/root/robots.txt          public_html/robots.txt
cp patches/api/sitemap.php          public_html/api/sitemap.php
```

Then **submit** `https://equitycoffee.coffee/sitemap.xml` in:
- Google Search Console → Sitemaps
- Bing Webmaster Tools → Sitemaps

(`/sitemap.xml` is rewritten to `/api/sitemap.php` by the new `.htaccess`.)

---

## 6. PWA: manifest + service worker + offline page (1 hour)

```bash
cp patches/root/manifest.webmanifest    public_html/manifest.webmanifest
cp patches/root/sw.js                   public_html/sw.js
cp patches/root/offline.html            public_html/offline.html
cp patches/js/ec-pwa.js                 public_html/js/ec-pwa.js
```

Generate icons with [realfavicongenerator.net](https://realfavicongenerator.net/) → drop into `/images/icons/`.

Add to **every** page `<head>` (or to your shared head partial):

```html
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#3E2723">
<link rel="apple-touch-icon" href="/images/icons/apple-touch-icon.png">
<script src="/js/ec-pwa.js" defer></script>
```

---

## 7. Analytics — PostHog (1 hour)

1. Sign up free at posthog.com (EU region for GDPR), or self-host on a $5 VPS.
2. Drop `patches/js/ec-analytics.js` at `/public_html/js/ec-analytics.js`.
3. In your shared `<head>`, set the key and include the script:
   ```html
   <script>window.EC_POSTHOG_KEY='phc_xxx';window.EC_POSTHOG_HOST='https://eu.i.posthog.com';</script>
   <script src="/js/ec-analytics.js" defer></script>
   ```
4. After login, expose user info to the script:
   ```html
   <script>window.EC_USER = { id: 42, role: 'roaster', plan: 'pro', country: 'AE' };</script>
   ```
5. Build the "Activation Funnel" dashboard in PostHog: signup → profile completed → first lot/RFQ → first deal.

---

## 8. SEO `<head>` partial + structured data (2 hours)

For pages that already are PHP (or any HTML you can convert by adding a `.php` extension and wrapping with `<?php require 'partials/seo_head.php' ?>`), use `patches/inc/seo_head.php`.

For pure HTML pages, copy the rendered output once, replace the inline `<head>` block.

For `lot.html`, add JSON-LD `Product` populated from your row — see `SEO_AUDIT.md § S-07`.

---

## 9. Database indexes (30 min, off-peak)

```bash
# Take a snapshot first
mysqldump --single-transaction $DB_NAME > pre-index-backup.sql

# Apply
mysql $DB_NAME < patches/sql/2026_indexes.sql
```

Watch the slow query log before/after to confirm wins. If a column name is wrong,
that single CREATE INDEX statement errors and the rest continue.

---

## 10. Trust-score table + procedure

```bash
mysql $DB_NAME < patches/sql/2026_trust_score.sql
```

Schedule the rebuild every 6 h. **cPanel cron**:
```
0 */6 * * * mysql -u $DB_USER -p"$DB_PASS" $DB_NAME -e "CALL sp_recompute_trust_scores()" >/dev/null 2>&1
```

Surface in UI:
```html
<span class="ec-trust" data-tier="A">
  <i class="fa-solid fa-shield-halved"></i>
  Trust <span class="ec-trust__num">87</span>
</span>
```

(`ec-improvements.css` styles the badge and tiers.)

---

## 11. Append the polish CSS

```bash
cp patches/css/ec-improvements.css   public_html/css/ec-improvements.css
```

Include after `ec-design-system.css` on every page.

---

## Rollback

Each step writes to one file/path. To roll back:

| Step | Roll back |
|---|---|
| 1 (config) | restore previous `inc/config.php`, edit secrets back |
| 2 (.htaccess) | restore previous root `.htaccess` and `uploads/.htaccess` |
| 3 (artifacts) | move files from `private/changelog` back if truly needed |
| 4 (security.php) | remove `require __DIR__ . '/_security.php'` lines |
| 5 (sitemap) | delete `robots.txt` and `api/sitemap.php` |
| 6 (PWA) | unregister: in DevTools → Application → Service Workers → Unregister |
| 9 (indexes) | `DROP INDEX idx_…` per-line |
| 10 (trust score) | `DROP TABLE ec_supplier_trust_scores; DROP PROCEDURE sp_recompute_trust_scores;` |

---

## Sanity checks (run after each step)

```bash
# Site loads
curl -I https://equitycoffee.coffee/
# Headers
curl -sI https://equitycoffee.coffee/ | grep -iE 'content-security|strict-transport|x-frame|referrer'
# Sitemap
curl -s  https://equitycoffee.coffee/sitemap.xml | head -20
# Robots
curl -s  https://equitycoffee.coffee/robots.txt | head -10
# PWA
curl -sI https://equitycoffee.coffee/manifest.webmanifest
curl -sI https://equitycoffee.coffee/sw.js
# Should fail (good)
curl -sI https://equitycoffee.coffee/README_PUBLISH_FIX.txt
curl -sI https://equitycoffee.coffee/inc/config.local.php
curl -sI https://equitycoffee.coffee/db/2026_02_11_premium_plans_grouped.sql
# Lighthouse
npx lighthouse https://equitycoffee.coffee --form-factor=mobile --quiet --view
```

If everything checks out, you've shipped **Phase 0** of the roadmap. Read `ROADMAP.md` for what's next.

---

## Need help?

- See `ANALYSIS.md` for the full audit reasoning.
- See `SECURITY_AUDIT.md` per-finding remediation.
- See `SEO_AUDIT.md` for page-by-page SEO playbook.
- See `DB_AUDIT.md` for schema rationalization.
- See `QUICK_WINS.md` for a 1-week shipping plan.
- See `ROADMAP.md` for the 90-day path to "top ecosystem".
