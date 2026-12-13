# Roadmap

## Phase 1 — Foundation ✅
Laravel 13 / PHP 8.4 / MySQL 8 project, Breeze auth, organizations & roles, row-level multi-tenancy
(scope + policies), business/location/keyword/competitor management, initial schema, Hebrew RTL +
English UI, Filament 5 admin (users, organizations, businesses, plans & limits, subscriptions, API usage
& cost controls, provider settings, audit log), configurable plans & limits with monthly quotas,
provider contracts with fakes, cost guard & kill switch, SSRF validator, prompt guard, audit log,
seeders & demo data, 117 automated tests (362 assertions).

## Phase 2 — Discovery & scan engine ✅ (see PHASE_2.md)
Business discovery wizard, provider layer (HTTP client, atomic budgets, cache, rate limits), real
Google Places / DataForSEO / PageSpeed drivers (off by default, not yet live-verified), native website
audit with SSRF-safe crawler, scan orchestrator (chained jobs + parallel batch, recovery), search /
keyword / competitor modules, evidence with availability states, rule-based findings, Visilumo Score v2,
customer dashboards, admin operations (scans, providers, prices, budgets, settings), retention, tests.

## Phase 3 — First paid value
1. Go-live of real providers: keys, one live verification scan each, price review, budget alerts by e-mail.
2. Free report funnel (`free` scan type) and PDF report (Hebrew RTL renderer) + one-time REPORT purchase.
3. AI recommendations and AI-assistant visibility, with provenance labels; versioned `ai_prompts` in admin.
4. Billing: payments, webhooks, idempotent events, self-service plan changes, coupons, refunds; iCount documents.
5. E-mail notifications (scan finished, score change, weekly digest).
6. Team invitations; transfer ownership; super-admin MFA.
7. DataForSEO Standard queue (cheaper, async) for scheduled scans; local-pack via Maps SERP if needed.
8. Review trends (only within provider terms), competitor change alerts.

## Phase 4 — Retention & scale
Tasks & progress tracking, agency multi-client views, data export, public marketing site,
Redis queue/cache when load requires, international locales.
