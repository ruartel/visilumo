# Product specification

## Vision
Help small and medium businesses — initially in Israel — understand how customers find them
(Google search, maps/listings, AI assistants such as ChatGPT and Claude, their own website,
reviews) and give them a short, prioritized list of actions to improve. International expansion later.

## Users and tenancy
- **User** — a person with a login. Can belong to several organizations.
- **Organization** — the billing and data-isolation unit (a business owner, a chain, or an agency).
  Holds businesses, members, the subscription and usage.
- **Roles** (per organization):

| Role | View businesses | Manage businesses / run scans | Manage members & org settings | Billing | Delete org |
|---|---|---|---|---|---|
| Owner | ✓ | ✓ | ✓ | manage | ✓ |
| Admin | ✓ | ✓ | ✓ | view | – |
| Member | ✓ | ✓ | – | – | – |
| Viewer | ✓ | – | – | – | – |

- **Super admin** — Visibora staff; uses the Filament panel at `/admin`. Not an organization role.

## Modules
| # | Module | Phase 1 status |
|---|---|---|
| 1 | Authentication & user management | ✅ Register/login/reset/verify (Breeze), locale preference, account deletion |
| 2 | Organizations & team members | ✅ Create/switch/settings/delete, add existing users, roles. Email invitations: Phase 2 |
| 3 | Business registration & discovery | ✅ Manual registration. Discovery via `BusinessDataProviderInterface`: Phase 2 |
| 4 | Locations & keywords | ✅ Primary location, keywords (Livewire), limits |
| 5 | Search visibility analysis | Contract + fake + DTOs; scanning Phase 2 |
| 6 | AI visibility monitoring | Contract + fake + prompt guard; Phase 2 |
| 7 | Website SEO & performance audits | Contract + fake; Phase 2 |
| 8 | Competitor monitoring | ✅ Manual competitors (plan-gated). Monitoring Phase 2 |
| 9 | Review & reputation analysis | Contract + fake; Phase 2 |
| 10 | AI recommendations | Phase 2 |
| 11 | Tasks & progress tracking | Phase 3 |
| 12 | Historical scores | Schema hook (`latest_score`, `scans`); Phase 2 |
| 13 | PDF reports | Phase 2 |
| 14 | Email notifications | Laravel mail (verification/reset) only; Phase 2 |
| 15 | Subscription management | ✅ Plans, limits, default FREE subscription, admin edit. Self-service Phase 2 |
| 16 | Payment processing | Contract + fake (hosted page, signed webhooks, idempotency); Phase 2 |
| 17 | iCount accounting | Contract + fake; Phase 2 after verifying official API docs |
| 18 | Super admin dashboard | ✅ Filament 5 |
| 19 | API usage & cost monitoring | ✅ Usage log, provider budgets, global budget, kill switch |

## Data honesty requirements
Reports must visibly separate **verified data**, **estimates**, **missing information** and
**recommendations** (`App\Enums\DataProvenance`). Fake/demo data is labelled **simulated**.
The product never fabricates reviews, rankings or competitor information.

## Initial plans (configurable in admin)
FREE (limited first audit) · REPORT 39 ILS one-time · PRO 79 ILS/month · BUSINESS 149 ILS/month · AGENCY custom.
See `BILLING.md` for limits.

## Non-goals (for now)
Native mobile apps, white-label agency portals, public API, ad-campaign management.
