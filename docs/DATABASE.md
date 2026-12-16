# Database

MySQL 8, `utf8mb4_unicode_ci`. Migrations in `database/migrations`.

## Conventions
- Tenant-owned tables have `organization_id` (FK → organizations, `cascadeOnDelete`) and an index starting with it.
- Money: integer minor units (`*_minor`, agorot). API cost: integer micro-units (`cost_micros`).
- Enums stored as short strings, cast to PHP backed enums.
- Translatable admin text (plan name/description) stored as JSON `{"he": "...", "en": "..."}`.
- Soft deletes only where recovery matters operationally (`organizations`, `businesses`);
  user-initiated deletions are hard deletes.

## Tables
| Table | Purpose | Notes |
|---|---|---|
| users | Accounts | `is_super_admin` (not mass-assignable), `locale`, `current_organization_id`, `last_login_at` |
| organizations | Tenants | `slug` unique, `owner_id`, `tax_id` (for invoices), soft deletes |
| organization_user | Memberships | `role` (owner/admin/member/viewer), unique (org, user) |
| plans | Plan catalogue | `code` unique, `billing_type`, prices in minor units, `is_default` |
| plan_feature_limits | Limits per plan | unique (plan, feature); `limit_value` NULL = unlimited |
| subscriptions | Org ↔ plan | status, interval, locked `price_minor`, provider ids (unique), period dates |
| organization_feature_overrides | Per-org limits | AGENCY/custom deals, optional `expires_at` |
| usage_counters | Monthly usage | unique (org, feature, `YYYY-MM`), row-locked on consume |
| businesses | Customer businesses | tenant-owned, website, status, `latest_score`, `last_scanned_at`, soft deletes |
| business_locations | Branches | tenant-owned, `is_primary`, lat/lng |
| business_keywords | Tracked keywords | unique (business, keyword, locale) |
| competitors | Competitors | manual or discovered |
| scans | Scan runs | `dedup_key`, unique nullable `active_lock` (one active scan per business+type), JSON input/result |
| api_usage_logs | Provider calls | provider, operation, tokens, `cost_micros`, cached/success |
| provider_settings | Provider config | `is_enabled`, encrypted `credentials`, `daily_budget_micros` |
| system_settings | Runtime settings | kill switch, global budget (cached 5 min) |
| audit_logs | Audit trail | append-only; org/user nullable so history survives deletions |
| jobs, failed_jobs, job_batches, cache, sessions, password_reset_tokens | Laravel | database drivers |

## Phase 2 tables
Migrations `2026_12_13_000001_phase2_discovery_and_scans` and `2026_12_14_000001_phase2_scan_engine`
(reversible). All tenant-owned unless noted.

| Table | Purpose | Notes |
|---|---|---|
| business_discovery_candidates | Listing candidates in the wizard | short-lived, pruned after 7 days |
| businesses (+ columns) | `identity_*`, `alternative_names`, `domain_aliases`, `field_sources`, `scan_frequency`, `next_scan_at`, `is_demo` | |
| business_keywords (+ columns) | `intent`, `location`, `device`, `priority`, `source`, `last_scanned_at` | |
| competitors (+ columns) | `relevance_score`, `relevance_breakdown`, `discovered_in_scan_id`, `category`, `monitoring_enabled`, `confirmed_at`, `rejected_at` | |
| scans (+ columns) | `trigger`, `progress`, `current_step`, `scope`, `coverage`, `estimated_cost_micros`, `cost_micros`, `quota_consumed`, `previous_scan_id`, `batch_id` | unique `active_lock` |
| scan_steps | One row per step | unique (scan, step), `is_optional`, `reason`, `error` (code only), `duration_ms` |
| search_queries | One keyword × language × device per scan | organic / local-pack / paid positions kept separately, provenance, error |
| search_results | Raw result rows | `result_type` organic/paid/local_pack, position, domain, `is_business`, `competitor_id`, `matched_by`; 180-day retention |
| website_audits | Audit per scan (business or competitor) | robots/sitemap status, https, ssl, section scores, check counts |
| website_audit_pages | Crawled pages | status, timings, analysis (no personal data); 180-day retention |
| website_audit_findings | Check results | unique (audit, `check_key`) |
| performance_audits | PageSpeed per strategy | 4 category scores, `lab_metrics`, `field_metrics` + scope, Lighthouse version |
| competitor_snapshots | Competitor metrics per scan | unique (competitor, scan), availability per metric, `provider_data_expires_at` |
| scan_results | Evidence: one metric per subject per scan | availability, provenance, provider, source URL, `expires_at`; unique (scan, subject, metric) |
| scan_findings | Rule-based findings | unique (scan, rule); severity, effort, status, params, evidence |
| business_scores | Score history | `overall` (nullable), `coverage`, `is_partial`, `simulated`, `version`, `weights`; unique scan |
| score_breakdowns | Category scores | score, weight, coverage, inputs |
| provider_requests | Paid-call reservations (not tenant-scoped) | status reserved/succeeded/failed/released, estimated vs actual cost, budget ids, cached normalized response |
| api_budgets | Budget counters (not tenant-scoped) | unique (scope, scope_id, period, period_key); limit / reserved / spent micros |
| api_usage_logs (+ columns) | `user_id`, `business_id`, `provider_request_id`, `request_type`, `estimated_cost_micros`, `http_status` | |

Planned later: `payments`, `payment_events`, `invoices`, `coupons`, `reports`, `recommendations`,
`tasks`, `ai_prompts`, `invitations`.

## Deletion behaviour
- Delete business → hard delete; locations, keywords, competitors, scans cascade.
- Delete organization → hard delete; all tenant rows cascade; audit rows keep `organization_id = NULL`.
- Delete user → sole-owned organizations are deleted; memberships elsewhere removed.

## Phase 3 tables
Migration `2026_12_16_000001_phase3_ai_engine` (reversible). Tenant-owned unless noted; every tenant table
has `organization_id` and its model uses `BelongsToOrganization`.

| Table | Purpose | Notes |
|---|---|---|
| ai_models | Provider models and prices (not tenant-scoped) | micro-USD per 1M tokens (input, cached input, output), per web search; `is_enabled`, `prices_checked_at` |
| ai_task_routes | Provider/model per task (not tenant-scoped) | fallback, token limits, temperature, timeout, retries, `max_cost_micros`, `web_search`, `is_enabled` |
| ai_prompts / ai_prompt_versions | Versioned prompts (not tenant-scoped) | draft / published / archived; `published_version_id` |
| ai_executions | One row per AI call | task, provider, model, prompt version, `context_hash`, `dedup_key`, tokens, cost, latency, status, error code, validation errors, validated output (for reuse), `reused_execution_id`; 180-day retention |
| business_goals | Owner goals | unique (business, goal), priority 1–3 |
| business_preferences | Budget, time, tech level, channels, audience | one per business |
| business_intelligence_reports | Report per request | status, depth, locale, version, fingerprint, components state, frozen context, summary, sections, coverage, cost, `quota_consumed` |
| intelligence_findings | Report findings | section, kind (verified/estimated/missing/recommendation), evidence ids, confidence |
| competitor_analyses, reputation_analyses | Component outputs | evidence, provenance; reputation sample metadata (`is_complete_history = false`) |
| business_opportunities | Opportunities | type, impact/effort/confidence, evidence |
| recommendations | Rule + AI recommendations | unique (business, fingerprint); status lifecycle, priority + score, steps, cost range, verification |
| recommendation_evidence | Evidence links | evidence id, label, value, provenance |
| action_plans / tasks | Plan and tasks | task fingerprint = recommendation fingerprint; status, phase, due date (`due_date_user_set`), completion source, `verified_at` |
| task_verifications | Scan-based checks | verified / not_verified / inconclusive |
| geo_queries | Owner-approved questions | type, locale, `is_branded`, `is_active`, version |
| geo_runs | GEO run | providers, samples, planned/completed/failed, comparability key, estimate/cost, `quota_consumed`, unique `active_lock` |
| geo_responses | One answer | question snapshot, provider, model, sample, status, `response_text` (expires), citations, tokens, cost |
| geo_mentions | Detected mentions | entity (business/competitor/other), method, confidence, type, excerpt, citation URL, order |
| geo_scores | Score per run | version, status, `ai_visibility_score` (nullable), rates, observations, coverage, by provider/query, competitors |
| generated_contents | Content drafts | type, locale, status generated/draft, content, notes, execution |
| advisor_conversations / advisor_messages | Advisor | private per user; summary; message evidence ids, `insufficient_data` |
| api_usage_logs (+ columns) | AI usage | `model`, `task_type`, `ai_execution_id`, `cached_tokens`, `web_search_calls` |
