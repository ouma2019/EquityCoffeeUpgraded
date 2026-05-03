# Contributing to Equity Coffee Upgrade Pack

Thanks for considering a contribution! A few rules to keep this codebase coherent across cPanel deployments.

## Ground rules

1. **No hard dependency on Composer / npm at runtime.** This pack must remain `git clone` → drop in cPanel → done. Build steps are fine for *contributors* but not for *deployers*.
2. **Idempotent migrations.** Every SQL file must use `CREATE TABLE IF NOT EXISTS`, `ALTER TABLE … ADD COLUMN IF NOT EXISTS`, and `INSERT … ON DUPLICATE KEY UPDATE`. Re-running any migration must be a no-op.
3. **Graceful degradation.** Any feature that depends on an external API (OpenAI, Twilio, Resend) must fall back to a free local behavior when the corresponding constant is missing. The site must never break because a key isn't set.
4. **Secrets stay out of the repo.** Use `.env.example` to document, never commit real values. The `.gitignore` already blocks `inc/config.local.php`, `.env`, and `inc/db_config.php`.
5. **Lint your PHP.** `php -l file.php` must return "No syntax errors" before pushing.
6. **Lint your CSS / JS too.** No `console.log`, no `var`, no `transition: all`.

## Branch & commit style

```
feat/<short-name>      – new feature
fix/<short-name>       – bug fix
docs/<short-name>      – docs-only change
refactor/<short-name>  – internal refactor
chore/<short-name>     – maintenance
```

Commits use Conventional Commits: `feat: add saved-search digest cron`, `fix: ec_lots index column name`, etc.

## Pull request checklist

- [ ] All PHP files pass `php -l`.
- [ ] Migrations are idempotent and named `YYYY_<purpose>.sql`.
- [ ] New endpoints are documented in `API_DOCS.md`.
- [ ] New endpoints have CSRF + rate-limit + same-origin where appropriate.
- [ ] No new third-party paid dependency without a free fallback.
- [ ] Updated `INSTALL_FREETIER.md` if the deploy steps changed.

## Local development

This pack targets cPanel/Apache + PHP 8.x + MySQL 5.7+/8.x. The simplest local mirror:

```bash
docker run --rm -p 8080:80 -p 3306:3306 \
  -v "$PWD/patches":/var/www/html \
  -e MYSQL_DATABASE=equitycoffee \
  -e MYSQL_ROOT_PASSWORD=local \
  webdevops/php-apache-dev:8.2
```

Then load the SQL migrations and visit `http://localhost:8080`.

## Reporting bugs

Open an issue with:
- Expected vs actual behavior
- PHP version (`php -v`)
- MySQL version (`mysql --version`)
- Relevant snippet from `/var/log/apache2/error.log` or `/var/log/php-fpm/error.log`
- Whether the issue reproduces with the **default free-tier** configuration

## Security disclosures

Please **do not** open public issues for security vulnerabilities. Email
`security@equitycoffee.coffee` with details and we'll respond within 72 hours.
