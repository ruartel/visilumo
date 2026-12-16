# Visilumo

Business digital-visibility SaaS for Israeli small and medium businesses: search and AI-assistant
visibility, website audits, competitor monitoring, reputation analysis, AI recommendations and
recurring audits. Hebrew (RTL) and English.

> **Status: Phase 3 (AI engine).** On top of the Phase 2 scan engine: evidence-based AI business
> intelligence reports, competitor/reputation/opportunity analysis, prioritized recommendations, action
> plans verified by scans, AI-assistant visibility (GEO) monitoring with its own score, a content studio
> (drafts only) and a read-only advisor. Real AI drivers (OpenAI, Anthropic, Gemini) and the Phase 2 data
> drivers are implemented but **off by default and not verified against the live APIs**; everything runs on
> fake providers (labelled Simulated) until keys are added, paid APIs are enabled and a model is enabled in
> the admin. Billing flows and the PDF report are Phase 4 — see `docs/ROADMAP.md`.

## Requirements
- PHP 8.4 with `intl`, `pdo_mysql`, `mbstring`, `bcmath`
- MySQL 8.0+
- Composer 2, Node.js 20+

## Local setup
```bash
cp .env.example .env            # set DB_* for MySQL
composer install
php artisan key:generate
npm install && npm run build
php artisan migrate --seed
php artisan serve               # http://localhost:8000
php artisan queue:work --tries=3   # in another terminal (database queue; scans run here)
php artisan schedule:work          # scheduled scans, recovery, budget reconcile, retention
```
With the default `QUEUE_CONNECTION=database` a scan runs only while a worker is running. Set
`QUEUE_CONNECTION=sync` locally to run scans inline. Seeding runs one simulated scan per demo business.
Demo accounts (local/staging only, password `password`):

| Email | Role |
|---|---|
| owner@visilumo.test | Owner of a demo organization on the AGENCY plan (4 fictional businesses) |
| viewer@visilumo.test | Read-only member of that organization |
| admin@visilumo.test | Super admin → `/admin` |

## Tests
```bash
mysql -e "CREATE DATABASE visilumo_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan test
```

## Documentation
| Doc | Contents |
|---|---|
| [CLAUDE.md](CLAUDE.md) | Rules for contributors and coding agents |
| [docs/PRODUCT_SPEC.md](docs/PRODUCT_SPEC.md) | Product scope, users, modules |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Modular monolith, tenancy, providers |
| [docs/DATABASE.md](docs/DATABASE.md) | Schema and conventions |
| [docs/SECURITY.md](docs/SECURITY.md) | Threat model and controls |
| [docs/BILLING.md](docs/BILLING.md) | Plans, limits, payments, iCount |
| [docs/PHASE_2.md](docs/PHASE_2.md) | Phase 2 scope, decisions and report |
| [docs/PHASE_3.md](docs/PHASE_3.md) | Phase 3 scope, plan limits, modules |
| [docs/AI_ARCHITECTURE.md](docs/AI_ARCHITECTURE.md) | AI request flow, context, evidence ids, report pipeline |
| [docs/AI_PROVIDERS.md](docs/AI_PROVIDERS.md) | AI drivers, capabilities, verified prices, enabling checklist |
| [docs/AI_PROMPTS.md](docs/AI_PROMPTS.md) | Prompt catalog, versions, admin publish/rollback |
| [docs/AI_SECURITY.md](docs/AI_SECURITY.md) | Prompt injection, output validation, rendering, abuse controls |
| [docs/AI_COSTS.md](docs/AI_COSTS.md) | AI budgets, cost per analysis / GEO run / plan |
| [docs/GEO_MONITORING.md](docs/GEO_MONITORING.md) | AI-assistant visibility method |
| [docs/GEO_SCORING.md](docs/GEO_SCORING.md) | AI visibility score formula |
| [docs/RECOMMENDATIONS.md](docs/RECOMMENDATIONS.md) | Recommendations, priority, action plan, verification |
| [docs/BUSINESS_ADVISOR.md](docs/BUSINESS_ADVISOR.md) | Goals, advisor, content studio |
| [docs/SCAN_ENGINE.md](docs/SCAN_ENGINE.md) | Scan types, steps, jobs, evidence, findings, scheduling |
| [docs/SCORING.md](docs/SCORING.md) | Visilumo Score formulas and comparison rules |
| [docs/API_PROVIDERS.md](docs/API_PROVIDERS.md) | External providers, real drivers, enabling checklist |
| [docs/API_COSTS.md](docs/API_COSTS.md) | Prices, estimated cost per scan, budget guards |
| [docs/DATA_RETENTION.md](docs/DATA_RETENTION.md) | What is kept, for how long, provider terms |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Phases |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Low-cost production deployment |
