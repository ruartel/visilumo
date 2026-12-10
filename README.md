# Visibora

Business digital-visibility SaaS for Israeli small and medium businesses: search and AI-assistant
visibility, website audits, competitor monitoring, reputation analysis, AI recommendations and
recurring audits. Hebrew (RTL) and English.

> **Status: Phase 1 (foundation).** Accounts, organizations, multi-tenancy, roles, businesses,
> configurable plans and limits, Hebrew RTL dashboard, Filament super-admin, fake providers, tests.
> Scanning, reports, billing flows and real integrations are Phase 2+ — see `docs/ROADMAP.md`.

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
php artisan queue:work          # in another terminal (database queue)
```
Demo accounts (local/staging only, password `password`):

| Email | Role |
|---|---|
| owner@visibora.test | Owner of a demo organization on the BUSINESS plan |
| viewer@visibora.test | Read-only member of that organization |
| admin@visibora.test | Super admin → `/admin` |

## Tests
```bash
mysql -e "CREATE DATABASE visibora_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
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
| [docs/API_PROVIDERS.md](docs/API_PROVIDERS.md) | External providers and cost control |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Phases |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Low-cost production deployment |
