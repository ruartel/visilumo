# External API providers

## Contracts (Phase 1: fakes only)
| Interface | Purpose | Candidate real providers (Phase 2) | Fake |
|---|---|---|---|
| `AiProviderInterface` | Recommendations, AI-visibility probing | OpenAI, Anthropic Claude | `FakeAiProvider` |
| `SearchProviderInterface` | Organic rankings | A licensed SERP API (no direct scraping) | `FakeSearchProvider` |
| `BusinessDataProviderInterface` | Listings, rating, reviews | Google Places | `FakeBusinessDataProvider` |
| `WebsiteAuditProviderInterface` | Performance/SEO audit | Google PageSpeed Insights | `FakeWebsiteAuditProvider` |
| `PaymentProviderInterface` | Hosted checkout, webhooks, refunds | Israeli/international gateway (TBD) | `FakePaymentProvider` |
| `InvoiceProviderInterface` | Accounting documents | iCount | `FakeInvoiceProvider` |

Drivers are selected in `config/visibora.php` (`VISIBORA_*_DRIVER`, default `fake`). An unknown driver
throws, so a typo can never silently call a paid API.

Fakes are deterministic, offline, cost 0, record usage rows (`provider = fake`) and mark all output
`DataProvenance::Simulated` (reviews prefixed `[Simulated review]`, domains under `example.com`).

## Rules for real implementations
1. Read and link the provider's **official documentation and terms** in this file before coding.
   Do not invent endpoints, parameters or response formats; map only documented fields.
2. Call `ApiCostGuard::ensureAllowed($provider)` immediately before every billable request.
3. Record every call with `ApiUsageRecorder` (tokens/units, `cost_micros`, success, cached, duration).
4. Return DTOs with correct `DataProvenance`; anything not returned is `null` / Missing — never estimated silently.
5. Respect caching/retention terms. Cache only what terms allow (keyed by normalized request), and
   record cache hits with `cached = true` and zero cost.
6. Outbound URLs from users go through `UrlSafetyValidator::assertSafeToFetch()`.
7. Credentials from `provider_settings` (encrypted) or `config/services.php`; never logged.
8. Timeouts, retries with exponential backoff for 429/5xx only, and a circuit breaker via the provider `is_enabled` flag.

## Cost control
| Control | Where |
|---|---|
| Global emergency kill switch | `/admin/api-usage-logs` header action → `system_settings.api.kill_switch` |
| Global daily budget (micro-USD) | same page; default from `VISIBORA_DAILY_API_BUDGET_MICROS` (5 USD) |
| Per-provider enable + daily budget | `/admin/provider-settings` |
| Per-organization quotas | plan limits + `usage_counters` via `EntitlementService::consume()` |
| Scan dedup & no concurrent duplicates | `scans.dedup_key`, unique `scans.active_lock`, unique queued jobs (Phase 2) |
| Retries with backoff | queued job `backoff()` (Phase 2) |
| Cost visibility | `/admin/api-usage-logs` with totals; dashboard widget shows today's spend vs budget |

## Provider notes (to complete before enabling)
- **OpenAI / Anthropic:** pricing per model changes; store per-model prices in `provider_settings.options`, not code.
  Check data-usage/retention settings for API traffic.
- **Google Places:** terms restrict caching of most content; place IDs may be stored. Attribution requirements apply when displaying data.
- **PageSpeed Insights:** keyed API with quotas; audits are slow — run in queue.
- **Search API:** choose a provider whose terms allow storing rank positions for historical charts.
- **iCount:** confirm auth method, document types, VAT handling and idempotency support in the official API docs.
