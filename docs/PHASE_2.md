# Phase 2 — Business discovery, data collection and scan engine

Status: **implemented** on branch `claude/project-thread-xmouuw` (PR #3). Real provider drivers are
implemented from official documentation and contract-tested with faked HTTP, but **not verified
against the live APIs** (no keys in development). Everything runs on fake providers by default.

## 1. Scope delivered
| Brief § | Area | Status |
|---|---|---|
| 1-4 | Discovery wizard: 5 steps, identity matching with explained confidence, manual path, field provenance, keyword suggestions | Done (part A) |
| 5 | Provider architecture: contracts for business data, search, website audit, performance, competitor discovery; DTOs; fakes; `ProviderHttpClient` with timeouts, retries, backoff, rate limits, cache | Done |
| 6 | Google Places (New): field masks, missing vs not requested, reviews optional, retention | Driver done, not live-verified |
| 7 | Search via DataForSEO: organic / ads / local pack separate, search context stored, domain + alias matching | Driver done, not live-verified |
| 8 | Keywords: intent, location, language, device, priority, source, last scan, pause; no fabricated volume | Done |
| 9 | Native website audit: technical, on-page, conversion checks; crawl limits; robots.txt; bot user agent; strict SSRF | Done |
| 10 | PageSpeed: mobile + desktop, lab vs field data separate | Driver done, not live-verified |
| 11 | Competitors: explainable relevance, confirm / reject / manual add / pause monitoring, like-for-like comparison | Done |
| 12 | Scan engine: orchestrator, one job per step, parallel batch, 7 types, 7 statuses, real progress, optional steps, idempotency, locks, retries, recovery | Done |
| 13 | Evidence with availability states; retention and cleanup jobs | Done |
| 14 | Visilumo Score v2 (30/20/20/15/10/5), coverage, minimum coverage, version, `SCORING.md` | Done |
| 15 | Rule-based findings, Hebrew and English | Done (about 30 rules) |
| 16 | Tables | Done (see `DATABASE.md`) |
| 17 | `ApiBudgetService`: atomic reservations on global / provider / organization / scan budgets | Done |
| 18 | Plan limits: pages per audit, results per query, PageSpeed requests, scan frequency, API budget | Done |
| 19 | Dashboard: overview, search, website, competitors, history, live progress; RTL/LTR; demo labelling | Done |
| 20 | Filament: scans (steps, retry, cancel, failed filter), providers (enable/disable, prices, write-only credentials), API usage, budgets, scan settings (scoring, audit, competitors, retention) | Done |
| 21-22 | Security and tests | Done (221 tests) |
| 23 | Docs and `.env.example` | Done |

## 2. Main decisions
1. **Search provider: DataForSEO** (Live mode). Licensed API, cost returned per call, about $0.002 per
   10 results; Google result pages are never scraped. Standard (async, cheaper) queue left for Phase 3.
2. **Native website audit** instead of a paid crawler: no per-call cost, full control of SSRF and politeness.
3. **One job per step, chain + batch.** Progress is real (finished steps / all steps), failures are
   isolated, retries never repeat completed paid steps.
4. **Per-call atomic budget reservations** (`api_budgets` conditional update) instead of one per-scan
   reservation: concurrency-safe without Redis; scan admission checks that the whole estimate fits.
5. **Failed calls are not free**: they are settled at their estimate unless the provider reports a cost.
6. **Evidence table** (`scan_results`) with availability states, so "missing", "not collected",
   "restricted" and "stale" stay distinct and findings/score cite their inputs.
7. **Edited the unreleased PR 3 migration** (renamed columns, moved tables into the new migration).
   Any database that ran PR 3 locally needs `php artisan migrate:fresh --seed`.
8. **No `business_aliases` / `business_sources` tables**: existing columns cover them
   (`alternative_names`, `domain_aliases`, `identity_provider*`, `field_sources`).
9. **Places content retention 30 days** (configurable, 0 = strictest), Places responses not cached;
   needs legal confirmation (`DATA_RETENTION.md`).

## 3. Not done / blockers
- **Live verification of Google Places, DataForSEO and PageSpeed** needs keys/accounts created by the
  owner; prices and DataForSEO location/language codes must be confirmed then (`API_PROVIDERS.md`).
- **Legal review** of Google Places storage and display terms (attribution, derived data after expiry).
- Customer-facing retry of failed scans (admin only now).
- AI visibility, reports, recommendations, billing: Phase 3 (out of scope per brief §26).

## 4. Operations
```bash
php artisan queue:work --tries=3
php artisan schedule:work   # scans:recover-stale, scans:schedule, api:reconcile, visilumo:prune, discovery:prune-candidates
```
See `SCAN_ENGINE.md`, `SCORING.md`, `API_PROVIDERS.md`, `API_COSTS.md`, `DATA_RETENTION.md`, `SECURITY.md`.
