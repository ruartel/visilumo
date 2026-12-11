# Deployment

Target: cheap, boring, maintainable by one developer.

## Recommended early-stage setup (≈ low tens of USD/month)
- One small VPS (2 vCPU / 4 GB) in an EU or Israel region, managed with Laravel Forge or Ploi (or plain Ubuntu + Nginx + PHP-FPM 8.4).
- MySQL 8 on the same VPS initially, with automated daily off-site backups (e.g. to S3-compatible storage); move to managed MySQL when revenue allows.
- Queue: database driver, one `queue:work` process under Supervisor/systemd.
- Scheduler: `* * * * * php /path/artisan schedule:run`.
- Mail: a transactional provider (SES/Postmark/Mailgun) via SMTP/API.
- TLS: Let's Encrypt. Cloudflare in front (free tier) for DNS, caching of static assets, basic WAF.

## Server requirements
PHP 8.4 with `intl`, `pdo_mysql`, `mbstring`, `bcmath`, `openssl`, `curl`, `fileinfo`, `opcache`.
Composer platform check is disabled in `composer.json` (the dev sandbox ran PHP 8.3 for tooling);
run `composer check-platform-reqs --no-dev` on the server during deploy instead.

## Environment
```
APP_ENV=production
APP_DEBUG=false
APP_LOCALE=he
APP_URL=https://app.visilumo.example   # real domain
DB_CONNECTION=mysql
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
VISILUMO_PROVIDER_DRIVER=fake           # switch per provider only after Phase 2 verification
VISILUMO_PAYMENT_DRIVER=fake
VISILUMO_INVOICE_DRIVER=fake
VISILUMO_DAILY_API_BUDGET_MICROS=5000000
```

## Deploy script
```bash
php artisan down --retry=30
git pull --ff-only
composer install --no-dev --optimize-autoloader
composer check-platform-reqs --no-dev
npm ci && npm run build
php artisan migrate --force
php artisan db:seed --class=PlanSeeder --force   # idempotent; never DemoSeeder in production
php artisan optimize
php artisan filament:optimize
php artisan queue:restart
php artisan up
```

## First super admin
```bash
php artisan tinker --execute '$u = App\Models\User::where("email","you@yourdomain")->firstOrFail(); $u->forceFill(["is_super_admin"=>true])->save();'
```

## Operations checklist
- Backups tested by restore monthly.
- `failed_jobs` monitored (admin resource in Phase 2).
- Log rotation (`LOG_STACK=daily`), error tracking (e.g. Sentry free tier).
- Kill switch documented in the on-call notes: `/admin/api-usage-logs` → "Activate API kill switch".
