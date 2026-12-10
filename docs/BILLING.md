# Billing

## Principles
- Provider-independent: all gateway logic behind `PaymentProviderInterface`; all accounting behind `InvoiceProviderInterface`.
- Hosted payment pages only. Never store card numbers or CVV.
- Amounts: integers in minor units (agorot), currency `ILS` by default.
- Server-side verification of every payment event; idempotent webhook processing.
- Accounting documents (iCount) only after confirmed payment; one document per payment, ever.

## Plans (seeded defaults — all editable in `/admin/plans`)
| Code | Type | Price | Businesses | Team | Keywords/business | Competitors/business | Scans/mo | AI checks/mo | Site audits/mo | PDF/mo |
|---|---|---|---|---|---|---|---|---|---|---|
| free | free | 0 | 1 | 1 | 5 | 0 | 1 | 1 | 1 | 0 |
| report | one-time | 39 ILS (3900) | 1 | 1 | 10 | 3 | 1 | 1 | 1 | 1 |
| pro | recurring | 79 ILS/mo (7900), 790 ILS/yr (79000)* | 1 | 3 | 25 | 5 | 30 | 30 | 4 | 4 |
| business | recurring | 149 ILS/mo (14900), 1,490 ILS/yr (149000)* | 3 | 10 | 100 | 10 | 150 | 150 | 15 | 15 |
| agency | custom | configurable | 25 | 25 | 200 | 20 | 1000 | 1000 | 100 | 100 |

\* Annual prices (≈ 2 months free) and all limits are **assumptions** to be confirmed by the business owner.
Boolean features (`competitor_monitoring`, `reputation_analysis`, `ai_recommendations`, `scheduled_audits`)
are 0/1 per plan. Per-organization overrides (with optional expiry) support AGENCY deals.
The seeder never overwrites existing plans, so admin changes survive deploys.

VAT: whether displayed prices include VAT depends on the merchant's status (licensed vs exempt dealer);
to be decided with the accountant and reflected in the iCount document type configuration.

## Phase 2 flows (design)
**Checkout:** user picks plan/interval (+coupon) → server computes amount from DB (never from the
browser) → creates a `payments` row (`pending`, idempotency key = payment UUID) →
`createCheckout()` → redirect to hosted page. The browser return URL only shows status; it never activates anything.

**Webhook:** `POST /webhooks/{provider}` (CSRF-exempt, rate-limited) → `parseWebhook()` verifies
signature / re-fetches the transaction → insert into `payment_events` with unique
(provider, event_id); duplicates are acknowledged and ignored → match amount/currency against the
`payments` row → in one transaction mark paid and activate/extend the subscription → dispatch
`CreateAccountingDocument` job.

**Accounting (iCount):** job checks `invoices` for an existing row for this payment (unique
`payment_id`) → calls `createDocument()` with idempotency key `payment-{id}` → stores document id/number.
Document type comes from configuration matching the merchant's accounting setup
(`AccountingDocumentType`: tax invoice-receipt, tax invoice, receipt). Refunds create a credit document.
The exact iCount endpoints, auth and document-type codes must be taken from iCount's official API
documentation before implementation.

**Lifecycle:** upgrades take effect immediately (proration policy TBD); downgrades at period end,
blocked if current usage exceeds the target plan's count limits; cancellation sets
`cancel_at_period_end`; failed renewals → `past_due` with retry schedule and email, access kept for a
grace period, then downgrade to FREE; refunds via `refund()` with idempotency key + credit document.

**Duplicate-charge prevention:** one pending payment per (organization, plan, interval) at a time;
idempotency keys on gateway calls; unique provider ids; webhook event dedupe.
