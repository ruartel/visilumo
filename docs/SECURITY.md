# Security

## Tenant isolation
- Two independent layers: `OrganizationScope` (query filter + create/move guards) and policies
  (membership + permission). Cross-tenant IDs return 404. Covered by `TenantIsolationTest`.
- Livewire components lock IDs and re-authorize every action; `tenant` is persistent Livewire middleware.
- Admin panel is separate (`/admin`), gated by `is_super_admin`, which is not mass-assignable and
  cannot be removed from yourself.

## Authorization
Role → permission matrix in `App\Enums\OrganizationRole`. Policies: `BusinessPolicy`, `OrganizationPolicy`.
FormRequests authorize before validating. Ownership cannot be assigned through the UI; the last owner cannot be removed.

## Web protections
- CSRF: Laravel `PreventRequestForgery` on all web routes; only `webhooks/*` is excluded (signature-verified).
- XSS: Blade escaping everywhere; no `{!! !!}` on user or provider content. External links use `rel="noopener noreferrer nofollow"`.
- SQL injection: Eloquent/query builder bindings only.
- Mass assignment: explicit `$fillable`; strict mode in non-production throws on discarded attributes.
- Rate limiting: Laravel login throttling, `business-writes` limiter (30/min/user), `webhooks` limiter.
- Sessions: database driver; regenerate on login (Breeze).

## SSRF and URL handling (`UrlSafetyValidator`)
Input validation (`SafeExternalUrl` rule): http/https only, no credentials, ports 80/443 only, no IP
literals, no `localhost`/single-label/internal TLDs, max 2048 chars, valid (IDN) hostname.
Before any server-side fetch, `resolveSafe()` resolves DNS (IDN → ASCII) and rejects private, loopback,
link-local, CGNAT, multicast, documentation/benchmark and reserved ranges, IPv4-mapped and NAT64 IPv6
and other special-purpose IPv6 ranges. A host with any non-public record is refused.

`SafeHttpFetcher` (`app/Modules/Security/Http`) is the only client used for customer websites:
- **DNS rebinding:** the connection is pinned to the validated IPs (`CURLOPT_RESOLVE`), so the IP
  that was checked is the IP that is connected to.
- **Redirects** are followed manually (max 5); every hop is re-validated and re-pinned.
- http/https only (Guzzle `protocols`), ports 80/443, environment proxies ignored.
- Timeouts (connect 5 s, total 10 s per request, 120 s per audit), response size cap (2 MB,
  progress callback) and a decompressed-size cap (5 MB, zip bombs, `CappedSink`). A body over a cap is
  cut off, not treated as a failure. Never use Guzzle's `stream` option here: its PHP stream handler
  cannot pin the connection.
- Only GET requests. No forms are submitted, no JavaScript is executed (HTML is parsed with
  DOMDocument and `LIBXML_NONET`), no login or CAPTCHA is attempted.
- The crawler identifies itself (`VisilumoBot/1.0 (+https://visilumo.com/bot)`), reads robots.txt
  first, stays on the site's own host, honours Disallow rules and stops if the homepage is disallowed.
- Errors are reduced to short codes (`unsafe_url`, `timeout`, `ssl_error`, `client_error`, …). `client_error` (our own
  client failed; it is reported) and 401/403/429 answers leave "homepage loads" as not collected.

Google search result pages are never fetched or scraped; search data comes only from a licensed API.

## Secrets
- `.env` only for bootstrap secrets; never committed. Provider keys can be stored in
  `provider_settings.credentials` (Laravel `encrypted:array`, APP_KEY) — write-only in the admin UI, hidden from serialization.
- Keys are never sent to the frontend; all provider calls are server-side.
- Rotate `APP_KEY` only with a re-encryption plan (use `APP_PREVIOUS_KEYS`).

## External providers (Phase 2)
- All drivers default to `fake`; real drivers additionally require `VISILUMO_PAID_APIS_ENABLED=true`
  and an enabled provider row in the admin panel. Tests bind fakes and use `Http::preventStrayRequests()`;
  resolving a paid driver in the `testing` environment throws.
- Credentials are sent only in headers (`X-Goog-Api-Key`, HTTP Basic), never in URLs, and never logged.
  Usage logs and provider requests store operation, status code, duration, cost and a request hash only;
  cached responses are normalized data, not raw payloads.
- Provider error messages are not stored or shown: steps record a short code or an exception class name,
  customers see a translated reason.
- Queued scan jobs run as the scan's organization (`TenantContext::runAs`) and attribute usage with
  `UsageContext`; a test proves a job cannot write to another tenant even if another tenant is active.
- Admin scan settings are a whitelist of numeric keys with bounds; they cannot change drivers,
  credentials or security limits.

## AI safety and prompt injection
- `PromptGuard` keeps trusted instructions in the system prompt and wraps all external content in
  `<untrusted_data>` blocks, stripping markup, control characters and delimiter spoofing.
- System preamble requires labelling VERIFIED / ESTIMATE / MISSING / RECOMMENDATION and forbids invented facts.
- Model output is untrusted: escaped on render, never executed, never used to trigger privileged actions without validation.
- Phase 3: schema validation and evidence-id filtering of every structured answer (`AiResponseValidator`),
  `SafeMarkdown`/`SafeLink` for rendering, allow-listed prompt variables, fake-only prompt test runs,
  read-only advisor, drafts-only content studio, `ai-actions` rate limiter, AI budgets and kill switch.
  Details: [AI_SECURITY.md](AI_SECURITY.md).

## Payments
Hosted payment pages only; no card numbers or CVV ever touch Visilumo. Webhooks are verified
server-side (signature and/or re-fetch from the gateway) and processed idempotently by event id.
See `BILLING.md`.

## Audit logging
`AuditLogger` records: organization created/updated/deleted, member added/removed/role changed,
business created/updated/deleted, keyword/competitor changes, user deleted, admin super-admin
changes, kill switch and budget changes, scan start/finish/retry/cancel, finding status changes,
keyword pause/resume, competitor monitoring, provider enable/disable, provider credential changes
(the fact, never the value), price and scan-setting changes. Metadata must not contain secrets or payment data.

## Data deletion and retention
- Users can delete their account (sole-owned orgs and all their data are deleted).
- Owners can delete an organization (name confirmation). Businesses can be deleted by members with manage permission.
- Provider-content retention is enforced by `visilumo:prune`; see `DATA_RETENTION.md`.

## Known gaps (to address before launch)
- No 2FA for customers yet (Filament super admins: enable MFA in Phase 2).
- Email invitations and email-enumeration-safe "add member" flow.
- Security headers (CSP, HSTS) to be set at the web server / middleware level.
- Automated dependency scanning in CI (`composer audit`, `npm audit`).
