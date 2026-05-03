# Equity Coffee — Free-Tier Deployment Guide

> **Goal:** ship the entire upgrade pack on bare cPanel with **zero ongoing third-party costs**. Everything works without OpenAI, without Twilio, without Resend.

---

## What runs free on cPanel out of the box

| Capability | Free tier behavior |
|---|---|
| Public API v1 (lots, offers, suppliers, intelligence, EUDR, webhooks) | ✅ Works fully |
| **Open Trust Score** (compute + endpoint) | ✅ Works fully |
| **AI Deal Copilot** (without OpenAI key) | ✅ Falls back to **free keyword search** with smart filter extraction. Same response shape — widget unchanged. |
| **Coffee Pulse** public stats | ✅ Works fully |
| **EUDR-as-a-Service** dossier flow | ✅ Works fully |
| **WhatsApp click-to-chat** layer | ✅ Works fully (uses free `wa.me` URL scheme — no provider needed) |
| **SMS bot** (commands: HELP, LOTS, PRICE, RFQ…) | ✅ Endpoint live; logs only until you flip the SMS driver |
| **Producer Financing referral** | ✅ Works fully (capture form + admin queue + Zoho SMTP intro emails) |
| Webhooks (HMAC-signed) + retries | ✅ Works fully |
| Server-Sent Events real-time stream | ✅ Works fully |
| PWA + offline + installable | ✅ Works fully |
| Push notifications | ⚠️ Endpoint stored, requires VAPID keys (free to generate) — sender disabled by default |
| Email queue (Zoho SMTP primary) | ✅ Works fully (you already use Zoho) |
| Email Resend fallback | ❌ Optional — disabled if no key |

**Total monthly cost at zero spend: $0.** Everything in this repo runs on your existing cPanel.

---

## Step-by-step deploy (under 30 minutes)

### 1. Take backups
```bash
mysqldump $DB_NAME > backup-$(date +%F).sql
tar -czf html-$(date +%F).tgz public_html/
```

### 2. Clone or upload to cPanel
```bash
# Option A — git on the server (cPanel "Git Version Control")
cd ~ && git clone https://github.com/<your-org>/equity-coffee-upgrade.git
# Option B — upload the zip via File Manager and unzip
```

### 3. Move secrets OUT of web root
Create `/home/$USER/private/ec-secrets.php` from `.env.example` (keep DB constants only — leave the optional ones commented out for free tier).

### 4. Apply schema (3 SQL files in order)
```bash
mysql $DB_NAME < patches/sql/2026_indexes.sql
mysql $DB_NAME < patches/sql/2026_trust_score.sql
mysql $DB_NAME < patches/sql/2026_phase1_schema.sql
mysql $DB_NAME < patches/sql/2026_phase2b_whatsapp_financing.sql
```

### 5. Drop the patches
```bash
SRC=patches
DEST=$HOME/public_html

# root drop-ins
cp $SRC/root/.htaccess          $DEST/.htaccess
cp $SRC/root/uploads.htaccess   $DEST/uploads/.htaccess
cp $SRC/root/robots.txt         $DEST/robots.txt
cp $SRC/root/manifest.webmanifest $DEST/manifest.webmanifest
cp $SRC/root/sw.js              $DEST/sw.js
cp $SRC/root/offline.html       $DEST/offline.html

# inc helpers
cp $SRC/inc/config.php          $DEST/inc/config.php
cp $SRC/inc/seo_head.php        $DEST/inc/seo_head.php
cp $SRC/inc/_mail_queue.php     $DEST/inc/_mail_queue.php
cp $SRC/inc/_messaging.php      $DEST/inc/_messaging.php

# api
mkdir -p $DEST/api/v1 $DEST/api/sse $DEST/api/admin
cp -r $SRC/api/v1/*             $DEST/api/v1/
cp $SRC/api/_security.php       $DEST/api/_security.php
cp $SRC/api/_webhook_dispatch.php $DEST/api/_webhook_dispatch.php
cp $SRC/api/copilot_relay.php   $DEST/api/copilot_relay.php
cp $SRC/api/copilot_search.php  $DEST/api/copilot_search.php
cp $SRC/api/financing_lead.php  $DEST/api/financing_lead.php
cp $SRC/api/push_subscribe.php  $DEST/api/push_subscribe.php
cp $SRC/api/pulse_stats.php     $DEST/api/pulse_stats.php
cp $SRC/api/sitemap.php         $DEST/api/sitemap.php
cp $SRC/api/sms_inbound.php     $DEST/api/sms_inbound.php
cp $SRC/api/whatsapp_link.php   $DEST/api/whatsapp_link.php
cp $SRC/api/sse/notifications.php $DEST/api/sse/notifications.php
cp $SRC/api/admin/api_key_issue.php       $DEST/api/admin/api_key_issue.php
cp $SRC/api/admin/financing_leads.php     $DEST/api/admin/financing_leads.php

# js
mkdir -p $DEST/js
cp $SRC/js/*.js                 $DEST/js/

# css
cp $SRC/css/ec-improvements.css $DEST/css/ec-improvements.css

# public pages
cp $SRC/public/index.html           $DEST/index.html       # ⚠ replaces the home — back up!
cp $SRC/public/pricing.html         $DEST/pricing.html
cp $SRC/public/coffee-pulse.html    $DEST/coffee-pulse.html
cp $SRC/public/eudr-service.html    $DEST/eudr-service.html
cp $SRC/public/api-developers.html  $DEST/api-developers.html
cp $SRC/public/financing.html       $DEST/financing.html

# admin
mkdir -p $DEST/admin
cp $SRC/admin/financing-leads.html  $DEST/admin/financing-leads.html

# cron
mkdir -p $DEST/cron
cp $SRC/cron/*.php              $DEST/cron/
```

### 6. Schedule cron jobs (cPanel → Cron Jobs)

```cron
# Coffee Pulse cache, hourly
0 * * * * /usr/local/bin/php $HOME/public_html/cron/pulse_recompute.php >/dev/null 2>&1

# Email queue worker, every 5 minutes
*/5 * * * * /usr/local/bin/php $HOME/public_html/cron/mail_worker.php >/dev/null 2>&1

# Saved-search matcher, hourly
15 * * * * /usr/local/bin/php $HOME/public_html/cron/saved_search_matcher.php >/dev/null 2>&1

# Webhook retry, every 5 minutes
*/5 * * * * /usr/local/bin/php $HOME/public_html/cron/webhook_retry.php >/dev/null 2>&1

# Trust score, every 6 hours
0 */6 * * * mysql -u $DB_USER -p"$DB_PASS" $DB_NAME -e "CALL sp_recompute_trust_scores()" >/dev/null 2>&1
```

### 7. Smoke-test

```bash
# Public API root
curl https://equitycoffee.coffee/api/v1/

# Coffee Pulse stats
curl https://equitycoffee.coffee/api/pulse_stats.php

# Open Trust Standard methodology (public, no auth)
curl https://equitycoffee.coffee/api/v1/trust-score

# Free-tier copilot keyword search
curl -X POST https://equitycoffee.coffee/api/copilot_search.php \
  -H "Content-Type: application/json" \
  --data '{"query":"Ethiopian washed 84+"}' \
  -H "Origin: https://equitycoffee.coffee"
```

Visit:
- `https://equitycoffee.coffee/` (new home with copilot widget)
- `https://equitycoffee.coffee/coffee-pulse.html`
- `https://equitycoffee.coffee/financing.html`
- `https://equitycoffee.coffee/eudr-service.html`
- `https://equitycoffee.coffee/api-developers.html`
- `https://equitycoffee.coffee/pricing.html`

---

## Activating premium capabilities later

| Want this | Add to `/home/$USER/private/ec-secrets.php` | Approx cost |
|---|---|---|
| AI Copilot (gpt-5.2 NLU) | `define('OPENAI_API_KEY','sk-…');` | ~$0.02/search |
| Resend email fallback | `define('RESEND_API_KEY','re_…');` | Free up to 3k/mo |
| Real SMS / WhatsApp send | `define('EC_SMS_DRIVER','twilio');` etc. | Twilio pay-per-msg |
| Web Push notifications | `define('VAPID_PUBLIC_KEY','…');` `define('VAPID_PRIVATE_KEY','…');` | Free |

The widgets and endpoints **don't change** — flipping the switch in the secrets file is the only step.

---

## Rollback

```bash
# Restore files
tar -xzf html-YYYY-MM-DD.tgz -C ~

# Restore DB (drop new tables only)
mysql $DB_NAME -e "DROP TABLE IF EXISTS ec_api_keys, ec_webhooks, ec_webhook_deliveries,
                                            ec_saved_searches, ec_push_subscriptions, ec_mail_queue,
                                            ec_copilot_queries, ec_eudr_dossiers, ec_plans,
                                            ec_share_codes, ec_pulse_stats,
                                            ec_messaging_log, ec_whatsapp_clicks,
                                            ec_financing_leads, ec_financing_events, ec_financing_partners;"
```
