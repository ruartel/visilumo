# Phase 1 report (2026-12-10)

## Environment and versions (verified on Packagist before installing)
| Component | Version | Compatibility evidence |
|---|---|---|
| Laravel framework | 13.46.0 | requires PHP ^8.3 |
| PHP (test runtime) | 8.4.28 (`php:8.4-cli` + intl, pdo_mysql, bcmath) | composer `require.php = ^8.4`, `config.platform.php = 8.4.0` |
| MySQL | 8.0.46 | |
| Filament | 5.12.5 | `illuminate/contracts ^11.28|^12|^13`, `livewire ^4.4.9`, requires `ext-intl` |
| Livewire | 4.4.12 | `illuminate/support ^10–^13` |
| Laravel Breeze (Blade stack) | 2.4.3 | `illuminate/support ^12|^13` |
| PHPUnit | 12.x | Pest 5 not used (would force PHP 8.4 tooling everywhere; PHPUnit is the Laravel default) |
| Tailwind / Alpine / Vite | 3.x / 3.x / 8.x | Breeze defaults |

## Test results
`php artisan test` on PHP 8.4.28 + MySQL 8.0.46: **117 passed, 0 failed (362 assertions), ~10 s.**
Suites: tenancy isolation (9), members & roles (9), businesses incl. 11 SSRF cases & Livewire (21),
entitlements (7), providers/cost guard/payments/invoices (11), localization/RTL (6), admin panel (5),
account deletion (2), seeders/pricing (4), unit: SSRF DNS checks (14), prompt guard (3), role matrix (1),
plus Breeze auth/profile tests adapted to organizations.

## Notes
- Composer `platform-check` is disabled because the sandbox tooling PHP was 8.3; production deploy runs
  `composer check-platform-reqs` instead (see DEPLOYMENT.md).
- Skeleton `CLAUDE.md`/`AGENTS.md` (Laravel Boost boilerplate) were replaced with project rules; Boost was not installed.
