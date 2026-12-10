# Roadmap

## Phase 1 — Foundation ✅
Laravel 13 / PHP 8.4 / MySQL 8 project, Breeze auth, organizations & roles, row-level multi-tenancy
(scope + policies), business/location/keyword/competitor management, initial schema, Hebrew RTL +
English UI, Filament 5 admin (users, organizations, businesses, plans & limits, subscriptions, API usage
& cost controls, provider settings, audit log), configurable plans & limits with monthly quotas,
provider contracts with fakes, cost guard & kill switch, SSRF validator, prompt guard, audit log,
seeders & demo data, 117 automated tests (362 assertions).

## Phase 2 — First paid value
1. Scan engine: `ScanService` (dedup, active-lock, quota consume/release), queued jobs with backoff, scheduler for recurring audits.
2. Real providers after doc verification: Google PageSpeed, Google Places, one SERP API, one LLM (OpenAI or Claude), with cost recording.
3. Visibility score model (documented, explainable) + `business_scores` history + charts.
4. AI recommendations with provenance labels; versioned `ai_prompts` managed in admin.
5. PDF report (Hebrew RTL-capable renderer) + one-time REPORT purchase.
6. Billing: payments, webhook endpoint, idempotent events, subscriptions self-service (upgrade/downgrade/cancel), coupons, failed-payment handling, refunds.
7. iCount integration (post-payment documents, credit notes) after verifying official API.
8. Email notifications (scan finished, payment failed, weekly digest) via queued mail.
9. Team invitations by email; transfer ownership; super-admin MFA.
10. Admin: payments, invoices, coupons, prompts, reports, failed jobs, scan history resources.
11. CI (GitHub Actions: PHP 8.4 + MySQL 8, Pint, tests, `composer audit`).

## Phase 3 — Retention & scale
Tasks & progress tracking, competitor change alerts, reputation trends, agency multi-client views,
data export, public pricing/marketing site, Redis queue/cache when load requires, international locales.
