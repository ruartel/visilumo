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
VISILUMO_PROVIDER_DRIVER=fake           # per provider: see API_PROVIDERS.md "Enabling a real provider"
VISILUMO_PAID_APIS_ENABLED=false        # second switch; paid drivers are blocked while false
VISILUMO_PAYMENT_DRIVER=fake
VISILUMO_INVOICE_DRIVER=fake
VISILUMO_DAILY_API_BUDGET_MICROS=5000000
VISILUMO_MONTHLY_API_BUDGET_MICROS=100000000
VISILUMO_SCAN_BUDGET_MICROS=500000
VISILUMO_AI_PROVIDER=fake               # Phase 3: routes are configured in Admin → AI; keep fake until reviewed
VISILUMO_AI_KILL_SWITCH=false
VISILUMO_AI_AUTO_AFTER_SCAN=false       # automatic report after each scan costs quota and AI budget
VISILUMO_AI_DAILY_BUDGET_MICROS=2000000
VISILUMO_AI_MONTHLY_BUDGET_MICROS=30000000
# OPENAI_API_KEY= / ANTHROPIC_API_KEY= / GEMINI_API_KEY=   only when enabling a paid AI provider
```
Full list with comments: `.env.example`.

### Phase 3 (AI) rollout
1. Deploy with every AI route on `fake` (the default). `php artisan db:seed --class=AiSeeder --force`
   seeds prompts, disabled paid models and fake routes (idempotent, never overwrites admin edits).
   `DatabaseSeeder` already calls it.
2. Check Admin → AI → AI settings (kill switch off, budgets) and run one report on a demo business.
3. To go live with a provider follow AI_PROVIDERS.md "Enabling a paid provider" — one task first, watch
   Admin → AI → AI executions and the cost widget for a day, then widen.
4. Emergency: Admin → AI → AI settings → AI kill switch (applies to the next AI call), or
   `VISILUMO_AI_KILL_SWITCH=true` + `php artisan optimize`.

## Queue and scheduler
- Worker: `php artisan queue:work --tries=3 --max-time=3600` under Supervisor/systemd (one process is
  enough at launch; scans use a chain plus a batch, which needs the `job_batches` table, already migrated).
- Scheduler (cron every minute) runs: `scans:recover-stale` (10 min), `scans:schedule` (hourly),
  `api:reconcile` (15 min), `ai:recover-stale` (15 min), `discovery:prune-candidates` and `visilumo:prune` (daily).
- AI reports use a job chain and GEO runs a batch on the same database queue; one worker is enough at launch.
- After changing admin scan settings no restart is needed (steps re-read them); after a deploy run
  `queue:restart`.

## Deploy script
```bash
php artisan down --retry=30
git pull --ff-only
composer install --no-dev --optimize-autoloader
composer check-platform-reqs --no-dev
npm ci && npm run build
php artisan migrate --force
php artisan db:seed --class=PlanSeeder --force   # idempotent; never DemoSeeder in production
php artisan db:seed --class=AiSeeder --force     # idempotent; prompts, disabled paid models, fake routes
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
- Failed or partial scans: `/admin/scans` (filter "Failed or partial", navigation badge for the last 24 h).
- Budgets: `/admin/api-budgets`; kill switch on that page and on `/admin/api-usage-logs`.
- Log rotation (`LOG_STACK=daily`), error tracking (e.g. Sentry free tier).
- Kill switch documented in the on-call notes: `/admin/api-budgets` → "Activate API kill switch".
- Migrating an environment that ran the unreleased PR 3 migration: run `php artisan migrate:fresh --seed`
  (local/staging only) — that migration was edited before release.
