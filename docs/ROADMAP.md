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

## Phase 3 — AI intelligence engine, GEO monitoring, growth advisor ✅ (see PHASE_3.md)
Multi-provider AI layer (OpenAI, Anthropic, Gemini contract-tested; fake default), versioned prompts with
admin publish/rollback, evidence-based business intelligence report, competitor/reputation/opportunity
analysis, prioritized recommendations, action plan with scan verification, GEO monitoring with its own AI
visibility score, content studio (drafts), read-only advisor, AI budgets and kill switch, admin AI pages.

## Phase 4 — Go-live and first paid value
1. Supervised live verification of each AI provider (one call each, price re-check) and of Phase 2 providers.
2. Billing: payments, webhooks, idempotent events, self-service plan changes, AI add-on packs; iCount documents.
3. Free report funnel and PDF report (Hebrew RTL) including AI summary and AI visibility.
4. E-mail notifications (report ready, GEO change, weekly digest of tasks).
5. Scheduled GEO runs (weekly) with trend charts per comparability series; budget alerts by e-mail.
6. Perplexity driver once pricing can be verified; Google AI Overviews only via an official/licensed source.
7. Team invitations; transfer ownership; super-admin MFA.
8. Review trends and competitor change alerts (within provider terms).

## Phase 5 — Retention & scale
Tasks & progress tracking, agency multi-client views, data export, public marketing site,
Redis queue/cache when load requires, international locales.
