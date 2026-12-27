# Scan engine

A scan collects evidence about one business, derives findings and computes the Visilumo Score.
Code: `app/Modules/Scans` (orchestration), `app/Modules/Scans/Steps` (one class per step),
`app/Modules/Evidence`, `app/Modules/Scoring`, `app/Modules/WebsiteAudit`, `app/Modules/Competitors`.

## Types
| Type | Started by | Steps (config `visilumo.scans.profiles`) | Quota |
|---|---|---|---|
| `initial` | onboarding wizard | discover → details → search → website → pagespeed → competitors → competitor metrics → normalize → score | `monthly_scans` |
| `manual` | customer ("Run scan") | details → search → website → pagespeed → competitors → competitor metrics → normalize → score | `monthly_scans` |
| `website_only` | customer | website → pagespeed → normalize → score | `monthly_website_audits` |
| `competitor` | customer | competitors → competitor metrics → normalize | `monthly_scans` |
| `scheduled` | `scans:schedule` | as manual, without competitor discovery | `monthly_scans` |
| `full` | admin / future reports | as manual | `monthly_scans` |
| `free` | free report (Phase 3 funnel) | details → search (≤3 keywords) → website (1 page) → pagespeed (mobile) → normalize → score | `monthly_scans` |

Customers may start only `manual`, `website_only` and `competitor` (`ScanType::userStartable()`).
`finalize` is appended to every type. Plan limits narrow each scan: the resolved scope (keywords,
pages, results per query, strategies, competitors) is stored in `scans.scope` (`ScanScopeResolver`).

## Lifecycle
```
pending → queued → running → completed | partially_completed | failed | cancelled
```
- **Start** (`ScanService::start`, one DB transaction, no external calls):
  1. Refuse if `scans.active_lock = business:{id}` exists (unique column = one active scan per business).
  2. Return today's identical finished scan instead of starting a new one (`dedup_key` of type + inputs + profile details).
  3. Resolve scope, estimate cost (`ProviderPricing`), check kill switch and budgets (`ScanBudget::assertCanStart`).
  4. Consume quota, create the scan and its `scan_steps` rows.
  5. After commit, `ScanOrchestrator::dispatch()`.
- **Orchestration** (`ScanOrchestrator`): a `Bus::chain` of step jobs. `collect_search_results`,
  `audit_website` and `fetch_pagespeed` are independent and run as one `Bus::batch` (allow failures)
  inside the chain. `FinalizeScanJob` is last, and also dispatched from the chain's `catch`.
- **Step execution** (`ScanStepExecutor`), per job:
  - runs as the scan's organization (`TenantContext::runAs`) and attributes usage (`UsageContext`);
  - claims the step row atomically (`pending → running`), so a duplicate job does nothing;
  - outcome mapping: `StepSkipped` → skipped with reason; `ApiCallBlocked` → skipped `api_{reason}`;
    `ProviderNotConfigured` → skipped; `TransientProviderError` → job released with backoff, last try → failed
    `provider_unavailable`; `ProviderRequestFailed` → failed with the provider error code; any other
    exception → failed with the exception **class name only** (no message is stored or shown);
  - updates `progress` (finished steps / all steps) and `current_step`; records `duration_ms`.
- **Finish** (`ScanService::finish`, idempotent): unfinished steps become `skipped/scan_stopped`;
  status from steps: no failures → completed; some data step succeeded and some failed → partially
  completed; all attempted data steps failed → failed. Failed/cancelled scans refund the quota.
  Releases `active_lock`, sums actual cost from `api_usage_logs`.
- **Retry** (admin, or later customer): failed/skipped steps plus normalize/score/finalize go back to
  pending; quota is not consumed again; completed steps are not repeated.
- **Recovery** (`scans:recover-stale`, every 10 min): active scans with no update for
  `stale_after_minutes` are resumed once, then failed.

No database transaction is held while a provider is called: steps write their results after each call.

## Steps
| Step | Optional | Writes | Skips with |
|---|---|---|---|
| `discover_business` | yes | discovery candidates | `already_linked`, `discovery_unavailable` |
| `fetch_business_details` | yes | `scan_results` (listing.*), expiry for Places content | `no_listing`, `provider_changed` |
| `collect_search_results` | yes | `search_queries`, `search_results` (organic / paid / local pack separately) | `no_keywords` |
| `audit_website` | yes | `website_audits`, `website_audit_pages`, `website_audit_findings` | `no_website`, `unsafe_url`, `robots_disallowed` |
| `fetch_pagespeed` | yes | `performance_audits` (lab and field data separate) | `no_website`, `quota_exceeded` |
| `discover_competitors` | yes | suggested `competitors` with relevance breakdown | `not_in_plan`, `no_competitors` |
| `collect_competitor_metrics` | yes | `competitor_snapshots` for confirmed, monitored competitors | `not_in_plan`, `no_competitors` |
| `normalize_results` | yes | `scan_results` (one row per metric with availability), `scan_findings` | — |
| `calculate_score` | yes | `business_scores`, `score_breakdowns` | `not_enough_data` |
| `finalize` | no | scan status, cost, lock release | — |

## Evidence model
Every metric is a `scan_results` row: subject (`business` or `competitor:{id}`), metric, value (JSON),
availability (`available`, `missing`, `not_applicable`, `not_collected`, `provider_unavailable`,
`restricted`, `stale`), provenance (`verified`, `estimated`, `missing`, `recommendation`, `simulated`),
provider, source URL, collected/expiry time. "Missing" (the provider says there is none) and
"not collected" (we could not check) are different states and are never turned into zero.

## Findings
`FindingsEngine` applies ~30 deterministic rules to the evidence (no AI). Each finding has a rule key,
category, severity (critical/high/medium/low), effort, parameters and the evidence rows it is based on.
Texts are in `lang/{he,en}/findings.php` (`rules.{rule}.title|description|action`). Customers can
dismiss or resolve findings.

## Competitors
`CompetitorDiscoveryService` takes candidates from organic results, local-pack results and listings,
excludes the business itself, known/rejected competitors and directory/social domains, and scores
relevance with `RelevanceScorer` (category 30, services 20, geography 25, shared keywords 25; unknown
factors are left out; at least two known factors needed; minimum relevance 40, admin-configurable).
Suggestions are never monitored until the user confirms them; monitoring can be paused per competitor.
Comparisons show only metrics collected the same way for both sides.

## Keywords
Keywords have intent (branded, local, commercial, informational, service), device, priority (1-3),
location, source and last scan time, and can be paused. Search volume and difficulty are **not**
shown: no reliable source is connected and values are never invented.

## Scheduling
`scans:schedule` (hourly) starts `scheduled` scans for active businesses with `scan_frequency`
(weekly/monthly) whose `next_scan_at` is due, at the longer of the business preference and the plan's
`scan_frequency_days`. Plans with 0 turn the schedule off. Quota or budget refusals retry the next day.

## Commands and schedule
| Command | Schedule | Purpose |
|---|---|---|
| `scans:recover-stale` | every 10 min | resume once, then fail stuck scans |
| `scans:schedule` | hourly | start due automatic scans |
| `api:reconcile` | every 15 min | settle provider reservations left by crashed workers (at their estimate) |
| `visilumo:prune` | daily 03:30 | retention (see DATA_RETENTION.md) |
| `discovery:prune-candidates` | daily 03:15 | delete unselected discovery candidates |
