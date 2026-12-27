# AI architecture (Phase 3)

## Request flow
```
Controller (FormRequest + policy useAi) → Service (quota, kill switch, feature switch)
  → AiManager::run(AiTaskRequest)
      1. kill switch → route (AiModelRouter: ai_task_routes row, else config defaults → fake)
      2. prompt version (PromptRepository::published or a pinned version id)
      3. render trusted variables (AiPromptRenderer) — untrusted text never enters the template
      4. token estimate vs route max_input_tokens; cost estimate vs per-call cap (AiCostEstimator)
      5. dedup key → reuse a successful execution (reuse_days) unless allowReuse=false
      6. lock on the dedup key (no duplicate in-flight calls)
      7. ai_executions row (running) → provider via AiProviderRegistry
           paid: model must be enabled → ProviderHttpClient::call (ApiCostGuard, atomic budget
           reservation incl. AI budgets, rate limit, retries on 429/5xx, settle actual cost, usage log)
      8. AiResponseValidator: JSON parse → schema (StructuredOutputValidator) → evidence filter
           invalid → one repair attempt with the error list → fallback route (if configured) → fail
      9. execution succeeded/failed with tokens, cost, latency; AiResult(output, provenance, citations)
```
`AiException` carries short codes only (`kill_switch`, `feature_disabled`, `route_disabled`,
`budget_exceeded`, `cost_too_high`, `context_too_large`, `provider_unavailable`, `provider_error`,
`invalid_output`, `busy`, `no_scan`, `no_queries`, `insufficient_data`, …) which map to translated messages.
An optional detail (`provider_unavailable:paid_apis_disabled`) is stored for the super admin only (AI_PROVIDERS.md).

## Business context and evidence ids
`BusinessContextBuilder::build(business, scan, locale)` produces a compact, bounded JSON pack and the list of
evidence ids that output may cite:

| Id | Meaning |
|---|---|
| `b.<field>` | Business profile field (name, category, city, website…) |
| `score.overall`, `m.<metric>` | Visilumo score and scan metrics (with availability/provenance) |
| `f.<rule>` | Rule-based finding from the scan |
| `c.<id>`, `c.<id>.<metric>` | Accepted competitor and its metrics |
| `r.<n>` | Review sample item (when reviews are available) |
| `g.score` | Latest AI visibility score |
| `goal.<goal>` | Owner goal |

Every value carries its provenance (verified / estimated / missing / simulated). Missing data is listed
as missing so the model can say so. The pack is size-bounded (`visilumo.ai.context.*`) and frozen on the
report so all components of one report see the same data.

## Intelligence report
`IntelligenceService::request()` → `business_intelligence_reports` row → `Bus::chain`:
`BuildBusinessContextJob` → one job per component → `FinalizeIntelligenceReportJob`.

| Component | Depth | Task | Output tables |
|---|---|---|---|
| intelligence | basic: `business_summary`, full: `business_intelligence` | summary, sections, findings | report.summary/sections, `intelligence_findings` |
| competitors | full + `ai_competitor_intelligence` + accepted competitors | `competitor_analysis` | `competitor_analyses` |
| reputation | full + `reputation_analysis` | `reputation_analysis` | `reputation_analyses` |
| opportunities | full | `opportunity_discovery` | `business_opportunities` |
| recommendations | always | rule sync + `recommendations` | `recommendations`, `recommendation_evidence` |
| action_plan | horizon > 0 | deterministic (no AI call) | `action_plans`, `tasks` |

Each component runs under its own lock with the tenant context set. `feature_disabled`,
`route_disabled` and `insufficient_data` mark a component **skipped**; other errors mark it **failed**.
Finalize: no completed component → report failed and the analysis quota is released; some failed →
partial; else completed. Components left pending/running by a crashed worker are failed as
`not_finished` (also by `ai:recover-stale`).

The report fingerprint covers the scan, the context (minus recommendations, which are report output),
depth, locale, components, prompt versions and routes. An identical request within `reuse_days` returns the
existing report without quota or AI calls.

## After a scan
`ScanFinished` → `HandleScanFinished`: sync rule-based recommendations, verify tasks against the new scan,
and optionally queue a report (`features.auto_after_scan`, off by default). It never fails the scan.

## Queues and schedule
All AI jobs run on the database queue (`visilumo.ai.queue`, default queue). GEO runs use `Bus::batch`
(`job_batches`). Scheduler: `ai:recover-stale` every 15 minutes, `visilumo:prune` daily (AI retention),
plus the Phase 2 commands.
