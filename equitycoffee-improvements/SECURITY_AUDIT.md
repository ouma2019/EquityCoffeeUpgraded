# Equity Coffee — Security Audit

> Read this **before** running any of the patches. Every finding is rated and mapped to a fix file.

---

## Severity ladder

- **P0 — exploit-ready**: rotate / patch within 24 h.
- **P1 — exploitable with effort**: patch within 7 days.
- **P2 — defense-in-depth**: patch within 30 days.

---

## Findings

### F-01 — Hardcoded DB credentials shipped publicly · **P0**

`inc/config.php`, lines ~30-34:
```php
if (!defined('DB_PASS')) define('DB_PASS', 'equitycoffee@2024');
```
**Risk:** anyone with the zip / a leaked backup has full DB read/write.  
**Fix:** rotate the DB password in cPanel **today**, then replace `inc/config.php` with `patches/inc/config.php` (no fallback). Move secrets to `/home/$USER/private/ec-secrets.php` (outside web root) and `require` from there.

### F-02 — Secrets folder accessible via web · **P0 if /config is reachable**

`config/payment_private.php` and `config/zoho_mail.php` are inside `public_html`. Even if PHP-protected, a misconfigured Apache restart or a `.bak` neighbor can expose them.  
**Fix:** add `Order deny,allow / Deny from all` `.htaccess` inside `/config/`, *and* move actual secret values to `/home/$USER/private/`.

### F-03 — Public web root contains source-control / patch leftovers · **P0 (info leak)**

Files at the root that should never ship:
```
README_PUBLISH_FIX.txt, FINAL_PRODUCTION_UPGRADE_README.txt,
LOT_TRANSFER_PATCH_README.txt, OFFER_WORKFLOW_INSTALL.txt,
PRACTICAL_LOGISTICS_SAMPLE_UPGRADE.sql, PREMIUM_NETWORK_UPGRADE.sql,
README_TRANSFER_UI_PATCH.txt, db/*.sql, sql/*.sql, *.bak (5 files)
```
**Fix:** delete from `public_html` (move to `/private/changelog/`). Defense-in-depth: the `.htaccess` patch denies `*.bak`, `*.sql`, `*.txt`, `README*`.

### F-04 — Static HTML dashboards · **P1**

Files like `farmer/dashboard-farmer.html`, `roaster/dashboard-roaster.html` are reachable by URL. Server-side role gating only happens when those pages call API endpoints. A page can leak structure / IDs / debug data before the API check fires.  
**Fix:**
1. Front-controller approach (preferred): rename `*.html` to `*.php`, include `inc/auth.php` + `requireRole(...)` at the top, then `readfile()` the original HTML body.
2. Quick path: top-of-page JS `<script>` that hits `/api/_health.php` with credentials and `location.replace('/login.html')` if not authorized — *plus* CSP that prevents the page from rendering before auth resolves.

### F-05 — No CSRF tokens visible on POST endpoints · **P1**

Searched 573 API files; none of the inspected ones (`auth.php`, `public_offer_submit.php`, `contact_supplier.php`) emit or verify a CSRF token.  
**Fix:** include `patches/api/_security.php`. Public flow:
```php
require __DIR__ . '/_security.php';
csrf_require();           // throws 403 if invalid
rate_limit('public_offer', 10, 60); // 10 / minute / IP
```
Frontend reads token from `/api/_security.php?token=1` once per session.

### F-06 — No global rate limiting on auth/forgot/contact/PayPal callbacks · **P1**

Brute force, password-reset enumeration, free spam channel, scraping all open. PayPal IPN replay risk if not signature-checked.  
**Fix:** `_security.php` ships file-backed token-bucket. Wire on:
- `api/auth.php` — 5/min/IP, 30/hr/IP
- `api/forgot-password.php` — 3/hr/email
- `api/contact_*.php`, `public_offer_submit.php`, `sample_request_create.php` — 10/min/IP
- PayPal IPN — verify HMAC + idempotency key from `ec_invoice_payments`.

### F-07 — Missing security headers · **P1**

No CSP, no HSTS, no X-Frame-Options, no Referrer-Policy, no Permissions-Policy.  
**Fix:** `patches/root/.htaccess` ships:
```
Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"
Header always set X-Frame-Options "SAMEORIGIN"
Header always set X-Content-Type-Options "nosniff"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
Header always set Permissions-Policy "camera=(), microphone=(), geolocation=(self)"
Header always set Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://www.paypal.com https://*.paypalobjects.com https://www.google.com https://www.gstatic.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; img-src 'self' data: blob: https:; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com data:; frame-src https://www.paypal.com https://www.google.com; connect-src 'self' https:;"
```
Tighten `script-src 'unsafe-inline'` once you remove inline `<script>` blocks.

### F-08 — File upload hardening · **P1**

`uploads/` accepts blog covers, payment proofs, partner proofs. Some subfolders have `.htaccess`; root `uploads/.htaccess` does not deny PHP execution comprehensively.  
**Fix:** `patches/root/uploads.htaccess` (place at `uploads/.htaccess`):
```apache
<IfModule mod_php.c>php_flag engine off</IfModule>
<IfModule mod_php7.c>php_flag engine off</IfModule>
<IfModule mod_php8.c>php_flag engine off</IfModule>
RemoveHandler .php .phtml .phar .php3 .php4 .php5 .php7 .php8
AddType text/plain .php .phtml .phar .php3 .php4 .php5 .php7 .php8
Options -Indexes -ExecCGI
<FilesMatch "\.(jpg|jpeg|png|webp|avif|gif|pdf|svg|csv|xlsx|docx|heic)$">Allow from all</FilesMatch>
<FilesMatch "\.(php|phtml|phar|cgi|pl|py|sh|exe|js|html|htm)$">Require all denied</FilesMatch>
```
Also: validate MIME server-side with `finfo_file()`, randomize filenames (`bin2hex(random_bytes(16))`), strip EXIF.

### F-09 — Session hardening · **P2**

Confirm in `inc/auth.php` (not viewed in full):
```php
session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_secure', '1');
session_regenerate_id(true);  // on login
```
Add `password_needs_rehash()` to upgrade legacy hashes silently on login.

### F-10 — SQLi exposure surface · **P2**

With 573 PHP files written over time, **one** un-prepared `$_GET` concatenation = full breach. Audit checklist:
```bash
grep -rE 'mysql(i)?_query\(.*\$' api/    # forbidden
grep -rE 'query\(\".*\$.*\"\)' api/      # very suspicious
grep -rE '\$_(GET|POST|REQUEST)\[.*\].*PDO' api/   # check binding
```
Mandatory: every `WHERE` value through prepared statements with `bindValue`.

### F-11 — GDPR / privacy obligations · **P2**

EU user data flows through `ec_buyer_profiles`, `ec_companies`, `ec_marketplace_leads`, `ec_messages`, `ec_contact_unlocks`, `contact_messages`. Required:
- DSAR export endpoint (`/api/me/export.php`) — emit ZIP of all rows owned by `user_id`.
- DSAR delete (`/api/me/delete.php`) — soft-delete + 30-day hard delete via cron.
- Cookie banner with consent log.
- Data Processing Agreement page (`/dpa.html`).
- Privacy Policy version log table (`ec_privacy_versions`).

### F-12 — Email injection / SPF / DMARC · **P2**

Confirm DMARC = `quarantine` or `reject`, SPF includes Zoho, DKIM signed. Set up `dmarc-reports@equitycoffee.coffee`. Tools: `mxtoolbox.com/dmarc.aspx`.

### F-13 — Logging & detection · **P2**

`audit_log` exists but no admin "security feed" view. Add admin alert when:
- > 5 failed logins / 5 min from one IP
- IP geolocation changes mid-session
- Contract signed from new device without 2-step

### F-14 — 2FA missing · **P2**

For admins / suppliers handling escrow, MFA is table-stakes. Add TOTP via `pragmarx/google2fa` (PHP, MIT). Required for any role that can `approve` deals or release escrow.

### F-15 — Backup & recovery · **P2**

Confirm:
- Nightly DB dump → off-site (S3 / Backblaze).
- Weekly file backup of `uploads/`.
- Documented restore drill (test once / quarter).
- Point-in-time replication for DB (cPanel rarely has this — consider managed MySQL like PlanetScale / RDS).

---

## Quick verification commands

```bash
# Dotfiles & secrets reachable?
curl -I https://equitycoffee.coffee/.env
curl -I https://equitycoffee.coffee/inc/config.local.php
curl -I https://equitycoffee.coffee/db/2026_02_11_premium_plans_grouped.sql
curl -I https://equitycoffee.coffee/README_PUBLISH_FIX.txt

# Headers
curl -I https://equitycoffee.coffee/ | grep -iE 'strict-transport|x-frame|content-security|referrer'

# Rate limit working?
for i in {1..10}; do curl -s -o /dev/null -w "%{http_code} " -X POST https://equitycoffee.coffee/api/auth.php -d 'email=x&password=y'; done
```

After Phase 0, all four `curl -I` should return 403 / 404, headers should be present, and the loop should hit 429 by request 6.
