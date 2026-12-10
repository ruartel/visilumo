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
| businesses | Customer businesses | tenant-owned, website, status, `latest_score`, soft deletes |
| business_locations | Branches | tenant-owned, `is_primary`, lat/lng |
| business_keywords | Tracked keywords | unique (business, keyword, locale) |
| competitors | Competitors | manual or discovered |
| scans | Scan runs | `dedup_key`, unique nullable `active_lock` (one active scan per business+type), JSON input/result |
| api_usage_logs | Provider calls | provider, operation, tokens, `cost_micros`, cached/success |
| provider_settings | Provider config | `is_enabled`, encrypted `credentials`, `daily_budget_micros` |
| system_settings | Runtime settings | kill switch, global budget (cached 5 min) |
| audit_logs | Audit trail | append-only; org/user nullable so history survives deletions |
| jobs, failed_jobs, job_batches, cache, sessions, password_reset_tokens | Laravel | database drivers |

## Phase 2 additions (planned)
`payments`, `payment_events` (unique provider event id → idempotent webhooks), `invoices`
(unique payment id → no duplicate accounting documents), `coupons`, `coupon_redemptions`,
`reports`, `recommendations`, `tasks`, `business_scores` (history), `ai_prompts` (versioned),
`invitations`.

## Deletion behaviour
- Delete business → hard delete; locations, keywords, competitors, scans cascade.
- Delete organization → hard delete; all tenant rows cascade; audit rows keep `organization_id = NULL`.
- Delete user → sole-owned organizations are deleted; memberships elsewhere removed.
