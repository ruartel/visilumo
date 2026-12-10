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
Before any server-side fetch, `assertSafeToFetch()` resolves DNS and rejects private, loopback,
link-local, CGNAT and reserved ranges (IPv4 and IPv6). Phase 2 HTTP clients must disable automatic
redirects and re-validate every hop, set timeouts and response-size limits.

## Secrets
- `.env` only for bootstrap secrets; never committed. Provider keys can be stored in
  `provider_settings.credentials` (Laravel `encrypted:array`, APP_KEY) — write-only in the admin UI, hidden from serialization.
- Keys are never sent to the frontend; all provider calls are server-side.
- Rotate `APP_KEY` only with a re-encryption plan (use `APP_PREVIOUS_KEYS`).

## AI safety and prompt injection
- `PromptGuard` keeps trusted instructions in the system prompt and wraps all external content in
  `<untrusted_data>` blocks, stripping markup, control characters and delimiter spoofing.
- System preamble requires labelling VERIFIED / ESTIMATE / MISSING / RECOMMENDATION and forbids invented facts.
- Model output is untrusted: escaped on render, never executed, never used to trigger privileged actions without validation.

## Payments
Hosted payment pages only; no card numbers or CVV ever touch Visibora. Webhooks are verified
server-side (signature and/or re-fetch from the gateway) and processed idempotently by event id.
See `BILLING.md`.

## Audit logging
`AuditLogger` records: organization created/updated/deleted, member added/removed/role changed,
business created/updated/deleted, keyword/competitor changes, user deleted, admin super-admin
changes, kill switch and budget changes. Metadata must not contain secrets or payment data.

## Data deletion and retention
- Users can delete their account (sole-owned orgs and all their data are deleted).
- Owners can delete an organization (name confirmation). Businesses can be deleted by members with manage permission.
- Respect provider terms: e.g. store only the identifiers a provider allows to be cached (such as
  place IDs) and refresh content within allowed windows; document per provider in `API_PROVIDERS.md` before enabling.

## Known gaps (to address before launch)
- No 2FA for customers yet (Filament super admins: enable MFA in Phase 2).
- Email invitations and email-enumeration-safe "add member" flow.
- Security headers (CSP, HSTS) to be set at the web server / middleware level.
- Automated dependency scanning in CI (`composer audit`, `npm audit`).
