# API costs

All costs are integer **micro-USD** (`cost_micros`, 1 USD = 1,000,000). Prices are never hard-coded:
they come from `provider_settings.options.unit_costs` (admin, `/admin/provider-settings`) or `.env`
(`VISILUMO_PRICE_*`), else a conservative `unknown_operation` estimate (0.05 USD) is reserved so an
unpriced call never looks free. Actual cost is recorded per call: DataForSEO returns it in the
response; for Google the configured price is charged. Failed calls are charged at their estimate
(never assumed free). Cache hits are recorded with cost 0.

## List prices used for the estimates (checked 2026-12-13, verify before enabling)
| Provider / operation | Visilumo operation | SKU | List price | Suggested `.env` |
|---|---|---|---|---|
| Google Places Text Search (field mask with phone, website, rating) | `business.find` | Text Search Enterprise | $35 / 1,000 (1,000 free per month) | `VISILUMO_PRICE_PLACES_TEXT_SEARCH_MICROS=35000` |
| Google Places Place Details (same fields + opening hours) | `business.get` | Place Details Enterprise | $20 / 1,000 (1,000 free per month) | `VISILUMO_PRICE_PLACES_DETAILS_MICROS=20000` |
| … with reviews (`VISILUMO_PLACES_INCLUDE_REVIEWS=true`) | `business.get` | Place Details Enterprise + Atmosphere | $25 / 1,000 | `25000` |
| DataForSEO Google Organic SERP, Live mode, depth 20 | `search.query` | 2 SERP pages × $0.002 | $0.004 per keyword | `VISILUMO_PRICE_DATAFORSEO_SERP_MICROS=4000` |
| PageSpeed Insights v5 | `performance.audit` | free (quota-limited) | $0 | `VISILUMO_PRICE_PAGESPEED_MICROS=0` |
| Native website audit | — | runs on our server | $0 | — |

Sources: [Google Maps Platform pricing](https://developers.google.com/maps/billing-and-pricing/pricing),
[DataForSEO Google Organic SERP pricing](https://dataforseo.com/pricing/serp/google-organic-serp-api).
DataForSEO bills depth in blocks of 10 results; the Standard queue ($0.0006 per page) is cheaper but
asynchronous and is not implemented yet (Phase 3 option).

## Estimated cost per scan (Pro plan, list prices, before Google's free monthly calls)
Assumptions: 10 active keywords, search depth 20, one linked Google listing, 3 confirmed competitors
with a Google place id and a website, PageSpeed mobile + desktop, no reviews field, no cache hits.

| Scan type | Calls | Estimated cost |
|---|---|---|
| `manual` | 10 SERP ($0.04) + 1 details ($0.02) + 1 competitor text search ($0.035) + 3 competitor details ($0.06) + PageSpeed ($0) | **≈ $0.155** |
| `scheduled` | as manual without competitor discovery | ≈ $0.12 |
| `initial` (onboarding) | manual + up to 3 name text searches ($0.105) | ≈ $0.26 |
| `website_only` | native audit + PageSpeed | $0 |
| `free` | 3 SERP ($0.012) + 1 details ($0.02) | ≈ $0.03 |

A Pro customer with 4 manual + 4 scheduled scans a month costs ≈ $1.10 at list price, inside the
plan's `api_budget_micros_per_month` (3,000,000 = $3). Repeated identical searches within 12 hours are
served from cache (`response_cache_minutes`), and Google's free monthly calls cover early volume.

## Guards (all enforced before a request is sent)
1. `ApiCostGuard`: kill switch → `VISILUMO_PAID_APIS_ENABLED` → provider row enabled in admin.
2. `ApiBudgetService::reserve()`: atomic conditional update on every applicable budget:
   global daily, global monthly, provider daily, organization monthly (plan), and per scan
   (`VISILUMO_SCAN_BUDGET_MICROS`, default $0.50). Any full budget → call blocked, step skipped.
3. `ScanBudget::assertCanStart()`: a scan is admitted only if its whole estimate fits.
4. Plan quotas: monthly scans, website audits, PageSpeed requests.
5. Rate limits per provider (`visilumo.http.rate_limits`), retries only on connection errors, 429 and 5xx.
6. `api:reconcile`: reservations left by a crashed worker are settled at their estimate.

Visibility: `/admin/api-usage-logs` (per call, totals), `/admin/api-budgets` (live counters),
dashboard widget (today's spend vs budget).
