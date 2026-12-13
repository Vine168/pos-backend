# Decisions

Choices made while building, with the reason. Change any of them by telling Claude / updating
this file and the code together.

## Phase 0 (2026-12-14)

The owner asked to proceed with the recommended defaults for the open Phase 0 questions.

1. **PHP 8.5 in Docker and CI.** Local machines may run newer PHP; `composer.json`
   `config.platform.php` is pinned to `8.5.0` so the lock file always installs in the container.
2. **Tests run on PostgreSQL** (`pos_testing` database), not SQLite, to match production
   behaviour (JSON, UUIDs, constraints, transactions).
3. **DTOs are plain `final readonly` PHP classes**, no `spatie/laravel-data`.
4. **Exchange rate is a whole number of riel per USD** (e.g. 4100), stored as an integer.
   ⚠️ *Assumption to confirm:* if shops need fractional rates (e.g. 4012.5), change `ExchangeRate`
   to a scaled integer before Phase 1 stores any rate.
5. **KHR rounding default: nearest ៛100, exact halves round up** (`RoundingMode::HalfUp`).
   Unit (៛1/100/500/1,000) and mode (half-up/up/down) are configurable per tenant.
   ⚠️ *To confirm:* whether cash change should instead always round in the shop's favour (`Down`).
6. **Tenancy fails closed.** Querying or writing tenant data without a tenant throws;
   `TenantContext::withoutTenancy()` is the only, explicit bypass.
7. **Laravel Boost not installed.** `AGENTS.md` points to `CLAUDE.md` instead.
8. **Product name not chosen yet.** `APP_NAME="POS"` placeholder.

Other choices:

- Strict types (`declare(strict_types=1)`) everywhere, enforced by Pint.
- Eloquent strict mode (lazy-loading, missing / discarded attributes throw) outside production.
- Default API rate limit 120 requests/minute per device/user (or IP); stricter limits come with
  PIN login and payment endpoints.
- Horizon dashboard open only in the local environment until the `super_admin` role exists.
- Khmer strings in `lang/km` were written by Claude and need review by a native speaker.
