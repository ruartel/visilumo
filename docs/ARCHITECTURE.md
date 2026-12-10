# Architecture

## Style: modular monolith
One Laravel application, one MySQL database, one queue (database driver). Code is grouped by
business capability under `app/Modules/*`, while framework-facing classes stay where Laravel
and Filament expect them (models, controllers, policies, Livewire, Filament resources). This keeps
the codebase navigable by a single developer and avoids microservice overhead, while module
boundaries make later extraction possible.

```
app/
  Enums/                    Shared enums (roles, permissions, features, provenance, statuses)
  Models/                   Eloquent models (+ Concerns/BelongsToOrganization, Scopes/OrganizationScope)
  Http/Controllers/         Thin controllers (Businesses/, Organizations/, …)
  Http/Requests/            FormRequests (validation + authorization)
  Http/Middleware/          SetLocale, ResolveCurrentOrganization ("tenant")
  Livewire/                 Thin interactive components (KeywordManager)
  Policies/                 Customer-facing authorization
  Filament/                 Super admin panel (resources, widgets, actions)
  Modules/
    Tenancy/                OrganizationService, AccountDeletionService
    Businesses/             BusinessService + DTOs
    Billing/                EntitlementService, Payment/Invoice contracts, DTOs, fakes
    Integrations/           AI/Search/BusinessData/WebsiteAudit contracts, DTOs, fakes,
                            ApiCostGuard, ApiUsageRecorder, PromptGuard
    Security/               UrlSafetyValidator (SSRF)
    Audit/                  AuditLogger
    Settings/               SystemSettings (runtime settings, cached)
  Support/                  TenantContext, Money
```

Dependency direction: Http/Livewire/Filament → Modules services → Models. Modules may depend on
other modules' services and on shared Enums/Models, never on Http.

## Request flow (customer app)
`web` middleware (+ `SetLocale`) → `auth` → `verified` → `tenant` (`ResolveCurrentOrganization`) →
route model binding → FormRequest (authorize + validate) → controller → service → models.

`tenant` is placed in the middleware priority list **before** `SubstituteBindings`, so bound models
are already tenant-scoped (a foreign ID yields 404, not 403).

## Multi-tenancy
- Shared database, `organization_id` column on every tenant-owned table, FK with cascade delete.
- `TenantContext` (scoped singleton, reset per request/job) holds the current organization.
- `BelongsToOrganization` trait: global `OrganizationScope`, auto-fills `organization_id`, refuses
  to create rows for another tenant, refuses to move rows between tenants.
- Policies independently verify membership + permission (defence in depth).
- Livewire: `tenant` and `SetLocale` are registered as persistent middleware; components lock IDs
  (`#[Locked]`) and re-authorize every action.
- Console, queue and admin contexts have **no** tenant by default (they see all rows). Queued jobs
  must call `TenantContext::runAs($organization, …)` or constrain queries explicitly.

## Entitlements (plans & limits)
`EntitlementService` resolves a limit as: organization override → active subscription's plan →
default plan. `NULL` = unlimited, `0` = disabled, no row = disabled. Count limits are checked with
`ensureAllowsAnother()` inside a transaction that locks the organization row; monthly quotas use
`consume()` with a row lock on `usage_counters` (atomic under concurrency) and `release()` for refunds.

## External providers
Six interfaces: `AiProviderInterface`, `SearchProviderInterface`, `BusinessDataProviderInterface`,
`WebsiteAuditProviderInterface`, `PaymentProviderInterface`, `InvoiceProviderInterface`.
`IntegrationServiceProvider` binds each to the driver configured in `config/visibora.php`
(`fake` only in Phase 1; unknown drivers throw at resolution). DTOs are immutable `readonly` classes.
See `API_PROVIDERS.md`.

## Async work (Phase 2 design)
Scans run as queued jobs on the database queue with `tries`, exponential `backoff()`, and
`ShouldBeUnique` keyed by business+scan type. The `scans` table enforces one active scan per
business+type via a unique `active_lock` column (set while pending/running, nulled on finish) and
supports deduplication via `dedup_key`. Recurring audits are dispatched by the scheduler.

## Localization
Hebrew default (`APP_LOCALE=he`), English available. Locale: user preference → session → default.
`dir="rtl|ltr"` is set on `<html>`; Tailwind logical utilities keep layouts mirrored. Translation key
parity between `lang/en` and `lang/he` is enforced by a test.

## Admin panel
Filament 5 panel at `/admin`, gated by `User::canAccessPanel()` (`is_super_admin`). Resources use
`SuperAdminAuthorization` instead of customer policies. Customer data (businesses) is read-only for staff.

## Key decisions
| Decision | Why |
|---|---|
| Single DB, row-level tenancy | Cheapest to run and simplest for one developer; isolation enforced in two layers and tested |
| Breeze (Blade) instead of a heavier starter kit | Matches the Blade/Livewire/Alpine/Tailwind stack, minimal moving parts |
| Database queue + cache | No Redis needed early; switch later via env |
| Plans/limits in DB, not config | Pricing changes without deploys |
| Integer micro-USD for API costs | LLM calls cost fractions of a cent; still integers |
| Fakes for every provider, fail-fast on unknown driver | Zero accidental spend in dev/test |
| Hard delete for customer deletions | Data-deletion requirements; audit trail keeps a non-PII record |
