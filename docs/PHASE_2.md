# Phase 2 — Business Discovery, Data Collection & Scan Engine

Status: **in progress** (part A implemented on branch `claude/project-thread-xmouuw`).
The Phase 2 brief arrived truncated at section 5 ("External Provider"). Everything that depends on
the remaining sections (exact provider choices, Google Places / PageSpeed field mappings, prices,
scheduling cadence) is kept behind the existing provider contracts and is marked **Pending spec** below.

## 1. What Phase 1 delivered (verified by inspecting the repository)
- Laravel 13 / PHP 8.4 / MySQL 8 modular monolith, Breeze auth, Livewire 4, Filament 5 admin.
- Organizations, roles, row-level tenancy (`BelongsToOrganization` + policies), `TenantContext`.
- Businesses, locations, keywords (Livewire `KeywordManager`), manual competitors.
- Plans and limits in the database, `EntitlementService` (count limits + monthly quotas).
- Provider contracts with deterministic fakes, `ApiCostGuard`, `ApiUsageRecorder`, kill switch,
  per-provider and global daily budgets, `UrlSafetyValidator`, `PromptGuard`, audit log.
- Schema prepared for scans (`scans.dedup_key`, unique `scans.active_lock`, `api_usage_logs.scan_id`).
- 117 tests. No "BizRadar" or "Visibora" strings remain in the codebase (checked with grep).

Docker setup is in a separate open PR (#2) touching only Docker/CI/README files; Phase 2 does not
depend on it and builds on `main`.

## 2. Scope of this delivery (part A)
| # | Objective | Status |
|---|---|---|
| 1 | Business discovery & identity confirmation (5-step wizard) | Implemented |
| 2 | Google Places integration | Contract + fake + cost plumbing. Real driver: **Pending spec** (§5) |
| 3 | Search engine data collection | Implemented against `SearchProviderInterface` (fake). Real SERP driver: **Pending spec** |
| 4 | Website technical audits | Implemented as a scan step (fake) |
| 5 | PageSpeed integration | Contract + fake. Real driver: **Pending spec** |
| 6 | Competitor discovery | Implemented (suggestions only, never auto-added) |
| 7 | Keyword management | Deterministic suggestions + editing in wizard; existing manager kept |
| 8 | Scan orchestration & background jobs | Implemented (`RunScanJob`, persisted steps, retries, stale recovery) |
| 9 | Data normalization | Implemented (`Normalizer`: names, phones, domains, keywords) |
| 10 | Digital visibility scoring | Implemented, model `v1`, explainable components |
| 11 | Historical scan comparison | Implemented (`ScanComparator`) |
| 12 | API usage & cost controls | Budget reservation per scan, per-scan cost, discovery rate limit |
| 13 | Customer scan dashboards | Live progress page, results, history |
| 14 | Super admin scan management | Filament `ScanResource` with cancel / retry |

## 3. Architectural decisions
1. **New modules, same conventions.** `app/Modules/Discovery` (matching, normalization, keyword
   suggestions, discovery service) and `app/Modules/Scans` (service, orchestration, steps, scoring,
   comparison, budget). Controllers and Livewire components stay thin; authorization in policies.
2. **Business is created at wizard step 1** with status `onboarding` so the wizard can be resumed and
   the `max_businesses` limit is enforced at the same point as the classic form. The classic
   create form is kept (not removed); the primary "Add business" button now opens the wizard.
3. **Identity matching is explainable and never automatic.** `IdentityMatcher` scores each candidate
   from name similarity, phone, website domain and city/address, returns points and a reason per
   signal, and flags ambiguity. The user must always click a candidate (or continue manually).
   Selecting a listing sets `identity_*` fields only; `ownership_status` stays `unverified`.
4. **Field provenance.** `businesses.field_sources` records `user` or `provider` per field. In step 3
   the user chooses per field which value to keep; provider values never overwrite silently.
5. **Discovery candidates are short-lived.** Stored in `business_discovery_candidates` so the user can
   compare them, then pruned daily (`discovery:prune-candidates`, unselected rows older than 7 days),
   because listing-provider terms (e.g. Google Places) restrict caching. Only the selected provider id
   is kept on the business.
6. **One orchestration job, persisted steps.** `RunScanJob` (unique per scan, 3 tries, backoff
   30/120/300 s) runs the steps of a scan in order. Each step's status is stored in `scan_steps`, so
   a retry skips completed steps and never repeats paid calls that already succeeded. A failing
   step does not abort the scan; the scan ends `completed`, `partial` or `failed`.
7. **Steps** (`app/Modules/Scans/Steps`): `business_profile` → `search_visibility` →
   `website_audit` → `competitor_discovery` → `scoring`. Steps that cannot run are `skipped` with a
   reason (no website, no listing, plan does not include it, quota used, API blocked). Missing stays missing.
8. **Quotas.** A full scan consumes one `monthly_scans`; the website step additionally consumes one
   `monthly_website_audits` (or is skipped when used up); competitor discovery requires the
   `competitor_monitoring` capability. Quota is released if the whole scan fails.
9. **Budget reservation.** Before dispatch, `ScanBudget` estimates the scan's cost from per-operation
   unit costs (`provider_settings.options.unit_costs`, falling back to `config('visilumo.cost_estimates')`;
   fakes cost 0) and reserves it under a lock: today's spend + other active reservations + estimate must
   fit the global daily budget, and a non-zero estimate is refused while the kill switch is on. The
   reservation is released when the scan finishes, and the actual cost (sum of `api_usage_logs` with the
   scan id) is stored on the scan. `ApiCostGuard` still runs before every paid call.
10. **Usage attribution.** A scoped `UsageContext` carries organization + scan id so every
    `ApiUsageRecorder` row made during a scan is attributed to it, without changing provider signatures.
11. **Scoring model v1** (`VisibilityScorer`, documented in §6). Components with no data are excluded
    and reported as missing; `coverage` shows how much of the model had data.
12. **Fakes stay honest.** All fake output is `simulated` and on `example.com` domains. To make local
    demos meaningful, `SearchQuery::$targetDomain` lets the fake place the business's own domain at a
    deterministic position; real drivers must ignore it and never send it to a provider.

## 4. Database changes (migration `2026_12_13_000001_phase2_discovery_and_scans`)
| Table | Change |
|---|---|
| businesses | + `alternative_names`, `services`, `service_areas`, `social_links` (JSON), `has_physical_location`, `country_code`, `onboarding_step`, `identity_provider`, `identity_provider_id`, `identity_match_score`, `identity_confirmed_at`, `field_sources` (JSON), `ownership_status`, `ownership_verified_at` |
| business_discovery_candidates | new, tenant-owned: provider listing snapshot, `confidence`, `confidence_band`, `match_breakdown`, `is_selected` |
| competitors | + `status` (active/suggested/dismissed), `domain`, `provider`, `provider_id`, `rating`, `review_count`, `discovery_score`, `discovery_reasons`, `discovered_in_scan_id` |
| scans | + `trigger`, `progress`, `reserved_cost_micros`, `cost_micros`, `quota_consumed`, `score_breakdown`, `score_model_version`, `previous_scan_id` |
| scan_steps | new, tenant-owned: per-step status, attempts, summary, error; unique (scan, step) |
| scan_keyword_results | new, tenant-owned: keyword, position (nullable), found, result URL, top domains, provenance |
| website_audits | new, tenant-owned: scores, metrics, strategy, provenance |
| business_scores | new, tenant-owned: score history (score, coverage, components, model version) |

## 5. Dependencies
No new Composer or npm packages. Everything uses Laravel 13 queues, cache locks, scheduler,
Livewire 4 polling and Filament 5 resources already installed.

## 6. Visibility score model v1
| Component | Weight | Input | Rule |
|---|---|---|---|
| Search | 35 | keyword results | per keyword: top 3 = 100, 4–10 = 70, 11–20 = 40, not found = 0; average |
| Website | 25 | website audit | average of returned Lighthouse-style category scores; no website = 0 (user-declared fact) |
| Listing & reputation | 25 | linked listing | rating/5 × 60 + min(reviews, 50)/50 × 40; no linked listing = missing |
| Profile completeness | 15 | business data | share of: website, phone, address or service areas, category, services, social links, linked listing, ≥ 3 keywords |

`score = round(Σ weight × component / Σ weight of available components)`; `coverage = Σ available weights`.
Each component stores its factors so the UI can explain the number. Any simulated input marks the score
as simulated.

## 7. Acceptance criteria
- [x] Wizard: 5 steps, works for businesses without a website and without a physical location.
- [x] Candidates show name, address, phone, website, category, rating, review count, provider id and an
      explained confidence score; ambiguous results are flagged; nothing is merged automatically.
- [x] Users can continue with manual data; selection ≠ verified ownership (`ownership_status` = unverified).
- [x] Step 3 distinguishes user-provided from provider-provided values per field.
- [x] Step 4 suggests deterministic keywords and lets the user edit/remove/add within plan limits.
- [x] Step 5 creates the scan, reserves budget, consumes quota, dispatches the job and redirects to live progress.
- [x] Duplicate scans are prevented (active lock) and scans are deduplicated per day.
- [x] Everything runs locally with fakes and no credentials; every fake datum is labelled simulated.
- [x] Score, components and comparison with the previous scan are shown; history is kept.
- [x] Super admin can list, inspect, cancel and retry scans.
- [x] Feature tests include cross-tenant and viewer-role negative tests; Hebrew/English key parity holds.
- [ ] **Pending spec:** real Google Places, PageSpeed and SERP drivers (after reading official docs).
- [ ] **Pending spec:** recurring scheduled scans cadence and AI-visibility probing.

## 8. Operations
```bash
php artisan queue:work --tries=3          # runs RunScanJob
php artisan schedule:work                 # scans:recover-stale (10 min), discovery:prune-candidates (daily)
```
