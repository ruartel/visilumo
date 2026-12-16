# CLAUDE.md — Visilumo

Guidance for AI coding agents (and humans) working in this repository. Keep it current.

## What this is
Visilumo is a Laravel 13 modular-monolith SaaS that measures and improves the digital visibility
of Israeli SMBs (search, AI assistants, website, reputation, competitors). Hebrew-first (RTL), English second.
Read `docs/PRODUCT_SPEC.md` and `docs/ARCHITECTURE.md` before larger changes.

## Stack
PHP 8.4 · Laravel 13 · MySQL 8 · Blade + Livewire 4 + Alpine + Tailwind 3 (Breeze) · Filament 5 (super admin at `/admin`)
· database queue · Laravel scheduler · PHPUnit 12.

## Commands
```bash
composer install && npm install && npm run build
php artisan migrate --seed          # plans + demo data (demo only in local/testing/staging)
php artisan test                    # full suite (MySQL database `visilumo_test`, see phpunit.xml)
./vendor/bin/pint                   # code style (run before committing)
php artisan queue:work --tries=3    # queue worker (database driver)
php artisan schedule:work           # scheduler (local): scans:schedule, scans:recover-stale, api:reconcile, ai:recover-stale, visilumo:prune
```
Docker alternative: `docker compose up -d --build` (app :8000, Mailpit :8025, MySQL :3307), then prefix
commands with `docker compose exec app` — see README "Run with Docker". `compose.yaml` must never set
`DB_DATABASE`/`DB_CONNECTION`/`MAIL_MAILER`/`QUEUE_CONNECTION` (env vars beat phpunit.xml; tests must hit `visilumo_test`).
Demo logins (local only): `owner@visilumo.test`, `viewer@visilumo.test`, `admin@visilumo.test` (super admin) — password `password`.

## Golden rules
1. **Tenant isolation.** Every customer-owned table has `organization_id` and its model uses
   `App\Models\Concerns\BelongsToOrganization`. Customer routes use the `tenant` middleware.
   Policies must check organization membership as a second layer. Never query tenant data with
   `withoutGlobalScopes()` in customer-facing code unless you add an explicit `organization_id` constraint.
   Livewire actions must re-authorize on every call.
2. **Thin controllers / Livewire.** Validation in FormRequests, authorization in policies, business
   rules in `app/Modules/*/…Service.php`. Pass DTOs (`app/Modules/*/Data`) into services.
3. **Plans & limits** are data, not code. Check them only through `EntitlementService`
   (`ensureAllowsAnother()` for counts, `consume()` for monthly quotas). Never hard-code plan codes in features.
4. **Money** is always an integer in minor units (agorot). API costs are integer micro-USD (`cost_micros`).
5. **External providers** only via the interfaces in `app/Modules/Integrations/Contracts` and
   `app/Modules/Billing/Contracts`, bound in `IntegrationServiceProvider`. Real implementations must:
   call `ApiCostGuard::ensureAllowed()` before every paid call, record usage via `ApiUsageRecorder`,
   validate outbound URLs with `UrlSafetyValidator::assertSafeToFetch()` (re-check each redirect),
   and be based on the provider's **official documentation** — never invent endpoints or payloads.
   Paid calls go through `ProviderHttpClient::call()` (guard, cache, rate limit, atomic budget
   reservation via `ApiBudgetService`, retries, settle, usage). Customer websites are fetched only with
   `SafeHttpFetcher` (DNS-pinned, manual redirects, size caps). Never scrape Google result pages.
6. **Honest data.** Every data point carries a `DataProvenance` (verified / estimated / missing /
   recommendation / simulated). Never fabricate reviews, rankings, ratings or competitor facts. Missing is missing.
7. **AI prompts.** Untrusted content goes only into `AiRequest::$untrustedContext` and is wrapped by
   `PromptGuard`. Treat model output as untrusted (escape on render, never execute).
8. **No paid APIs or real payments in development.** All drivers default to `fake`. Unknown drivers throw.
   Paid drivers also need `VISILUMO_PAID_APIS_ENABLED=true` and an enabled provider row; tests must use
   fakes or `Http::fake()` with `Http::preventStrayRequests()`. Prices are data (`ProviderPricing`), never code.
9. **Translations.** Every UI string goes through `__()` with keys in both `lang/en` and `lang/he`
   (a test enforces parity). Use logical Tailwind utilities (`ms-`, `me-`, `ps-`, `pe-`, `start-`, `end-`, `text-start`).
10. **Audit** security-relevant actions with `AuditLogger::log()`. Never log secrets, tokens or card data.

11. **Scans.** Each step is a class in `app/Modules/Scans/Steps` run by `ScanStepExecutor` (tenant context,
    atomic claim, error → short code). Optional steps skip with a reason instead of failing the scan. Never
    hold a DB transaction across a provider call. Evidence goes through `EvidenceWriter` with a
    `DataAvailability`; scoring changes must bump `visilumo.scoring.version` (see docs/SCORING.md).

12. **AI (Phase 3).** Every model call goes through `AiManager::run()` (kill switch, route, prompt version,
    cost cap, reuse, budget reservation, validation, `ai_executions`). Never call an AI provider directly.
    Output needs a schema in `AiSchemas`; factual items cite evidence ids from `BusinessContextBuilder`.
    Customer/third-party text only in `untrusted`. Render model text with `<x-ai.text>` (SafeMarkdown) or
    `{{ }}`. Quotas: consume before, release on failure. Never generate on page views. The model never sets
    priority, scores or plan logic. AI visibility (GEO) is scored separately and never changes the Visilumo
    score; GEO method changes bump `visilumo.ai.geo.method_version` (docs/GEO_SCORING.md). Prompts are
    versioned data (admin publish/rollback); seeding never overwrites them. See docs/AI_*.md.

## Where things live
- `app/Modules/Tenancy` — organizations, memberships, account deletion
- `app/Modules/Businesses` — business/location/keyword/competitor rules
- `app/Modules/Billing` — entitlements, payment & invoice contracts, fakes
- `app/Modules/Integrations` — AI/search/business-data/website-audit contracts, DTOs, fakes, cost guard, prompt guard
- `app/Modules/Security` — SSRF-safe URL validation and `SafeHttpFetcher`
- `app/Modules/Scans` — scan service, orchestrator, jobs, steps, scheduler (docs/SCAN_ENGINE.md)
- `app/Modules/WebsiteAudit`, `Search`, `Competitors`, `Evidence`, `Scoring`, `Retention`, `Discovery`
- `app/Modules/Audit`, `app/Modules/Settings`
- `app/Modules/Ai` — AI manager, router, registry, cost estimator, prompts, schemas, validator, safe rendering
- `app/Modules/Intelligence` — business context, report orchestration, components, jobs, scan listener
- `app/Modules/Recommendations`, `ActionPlans`, `Geo`, `Content`, `Advisor` — Phase 3 features
- `app/Filament` — super admin panel (authorizes on `is_super_admin`, not on customer policies)
- `app/Support/Tenancy/TenantContext.php` — current tenant (scoped singleton)

## Testing expectations
Add a feature test for every new route/action including a cross-tenant negative test and a role
(viewer) negative test. Keep the suite green on PHP 8.4 + MySQL 8.
