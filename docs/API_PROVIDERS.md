# External API providers

## Contracts and drivers
| Interface | Purpose | Drivers | Default |
|---|---|---|---|
| `BusinessDataProviderInterface` | Find a business listing, details, rating, review count, hours | `fake`, `google_places` | `fake` |
| `SearchProviderInterface` | Google results for a keyword: organic, ads and local pack (kept separate) | `fake`, `dataforseo` | `fake` |
| `PerformanceProviderInterface` | Lighthouse lab data and CrUX field data, mobile/desktop | `fake`, `pagespeed` | `fake` |
| `WebsiteAuditProviderInterface` | Technical, on-page and conversion checks | `fake`, `native` | `fake` |
| `CompetitorDiscoveryProviderInterface` | Candidate competitors from listings near the business | `ListingsCompetitorDiscovery` (uses the business-data driver) | — |
| `AiProviderInterface` | (Phase 3) recommendations, AI visibility | `fake` | `fake` |
| `PaymentProviderInterface`, `InvoiceProviderInterface` | Billing (not in Phase 2) | `fake` | `fake` |

Drivers are chosen in `config/visilumo.php` (`VISILUMO_SEARCH_DRIVER`, `VISILUMO_BUSINESS_DATA_DRIVER`,
`VISILUMO_PERFORMANCE_DRIVER`, `VISILUMO_WEBSITE_AUDIT_DRIVER`; `VISILUMO_PROVIDER_DRIVER` sets all).
An unknown driver throws. Paid drivers cannot be resolved in the `testing` environment.

## Status of the real drivers
| Driver | Built from | Tested | Live-verified |
|---|---|---|---|
| `google_places` | [Places API (New) Text Search](https://developers.google.com/maps/documentation/places/web-service/text-search), [Place Details](https://developers.google.com/maps/documentation/places/web-service/place-details), [field masks / SKUs](https://developers.google.com/maps/documentation/places/web-service/data-fields) | contract tests with faked HTTP (`RealDriversTest`) | **No** — needs an API key |
| `dataforseo` | [Google Organic Live Advanced](https://docs.dataforseo.com/v3/serp/google/organic/live/advanced/) | contract tests with faked HTTP | **No** — needs an account |
| `pagespeed` | [PageSpeed Insights API v5 runPagespeed](https://developers.google.com/speed/docs/insights/rest/v5/pagespeedapi/runpagespeed) | contract tests with faked HTTP | **No** — needs an API key |
| `native` audit | our code (`app/Modules/WebsiteAudit`) | unit/feature tests (robots, analyzer, checks, SSRF) | Not run against real sites from CI |

Do not describe these drivers as working in production until they were run once against the live API
with real keys and the output was checked.

## Shared HTTP layer (`ProviderHttpClient`)
Order for every paid call: `ApiCostGuard` (kill switch, `VISILUMO_PAID_APIS_ENABLED`, provider enabled)
→ response cache (only providers whose terms allow it) → rate limiter → atomic budget reservation
(`ApiBudgetService`) → request with timeouts → retries with exponential backoff (+ `Retry-After`) on
connection errors, 429 and 5xx only → settle actual cost → usage log. Errors are short codes
(`http_403`, `rate_limited`, `invalid_response`, `task_status_40501`, …). Known Google setup errors keep their reason
(`http_403:API_KEY_SERVICE_BLOCKED`, see `GoogleErrorReason`); `/admin` → API usage & costs explains each one.

## Google Places (New)
- `POST https://places.googleapis.com/v1/places:searchText` (`textQuery`, `languageCode`, `regionCode`, `pageSize`, `includePureServiceAreaBusinesses`, optional `locationBias`)
  and `GET https://places.googleapis.com/v1/places/{placeId}`; headers `X-Goog-Api-Key`, `X-Goog-FieldMask`.
- Listing search (wizard step 2): the automatic run searches name + city, then phone, then other names (max 3 paid calls, stops at
  a strong match) and hides places that share no name, phone or website. The search box takes free text, a place ID or a
  Google Maps link (`ListingQueryParser`; short links are resolved from their redirect, Google pages are never fetched).
- Demo listings (`fake_business_data`) are never offered or counted as linked in production or once a real driver is set.
- Field mask: id, displayName, formattedAddress, types, primaryType, national/international phone,
  websiteUri, rating, userRatingCount, businessStatus, googleMapsUri, location (+ regularOpeningHours on details).
  These include Enterprise fields (phone, website, rating, hours) → Enterprise SKU. `reviews` only with
  `VISILUMO_PLACES_INCLUDE_REVIEWS=true` (Enterprise + Atmosphere SKU).
- Fields the provider does not return are `missing`; fields we did not request are `not_collected`.
- Place IDs are validated (`^[A-Za-z0-9_-]{10,300}$`) before being put in a URL; a 404 = no listing.
- Responses are **not** cached. Content retention: see `DATA_RETENTION.md`. Display needs Google attribution.

## DataForSEO
- `POST https://api.dataforseo.com/v3/serp/google/organic/live/advanced`, HTTP Basic auth, one task
  per call: `keyword`, `location_code`, `language_code`, `device`, `depth`.
- Israel: `location_code` 2376 (`DATAFORSEO_LOCATION_CODE_IL`); Hebrew `language_code` `he`.
  **Verify both** with the free endpoints `/v3/serp/google/locations` and `/v3/serp/google/languages`
  before enabling (not verified live).
- Items of type `organic`, `paid` and `local_pack` are stored separately with `rank_group` as position;
  other SERP features are ignored. Status codes other than 20000 are failures. `cost` from the response
  is recorded as the actual cost. Responses are cached 12 h for identical tasks.
- The business is matched by its domain and `domain_aliases` (subdomains included); local-pack items by
  normalized name similarity ≥ 0.85 or domain.

## PageSpeed Insights v5
- `GET https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url&strategy&locale&category×4`,
  key in the `X-Goog-Api-Key` header. URL is SSRF-validated first.
- Category scores 0-1 → 0-100. Lab metrics from `lighthouseResult.audits[*].numericValue` (LCP, FCP, CLS,
  TBT, Speed Index, TTI). Field data from `loadingExperience.metrics` (URL) or `originLoadingExperience`
  (origin, labelled as such); CLS percentile is ×100 in CrUX. Lab and field data are stored and shown separately.
- Free API with quotas; responses cached 12 h. Each request also consumes the plan's
  `monthly_pagespeed_requests` quota.

## Native website audit
See `SECURITY.md` (fetcher) and `SCAN_ENGINE.md`. Pages per audit come from the plan
(`max_pages_per_audit`, 1-20) capped by `website_audit.max_pages`.

## Enabling a real provider (production checklist)
1. Create the provider account/key yourself and restrict the key (Google: API restriction to the one API, IP restriction to the server).
2. Put prices in `/admin/provider-settings` (unit costs) or `.env` (`API_COSTS.md`).
3. Store credentials in `/admin/provider-settings` (encrypted) or `.env`.
4. Set budgets: global daily/monthly, provider daily, plan `api_budget_micros_per_month`.
5. Set `VISILUMO_PAID_APIS_ENABLED=true` and the driver env var; enable the provider row.
6. Run one scan on an own test business and check the results, the usage log and the budgets.
