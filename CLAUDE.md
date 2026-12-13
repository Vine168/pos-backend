# CLAUDE.md — pos-backend

## Project
[Product Name] is a multi-tenant SaaS POS platform for small businesses in Cambodia (cafés, bubble tea shops, restaurants, mini-marts). This repo (`pos-backend`) is the Laravel backend. It provides:
1. REST API (`/api/v1`) for the POS web app (`pos-web`, a separate Vue 3 PWA repo).
2. Owner back office (Filament panel at `/office`).
3. Platform admin for the SaaS operator (Filament panel at `/admin`).
4. Customer QR menu (Blade + Livewire at `/m/{shop}`) — later phase.
5. Background jobs: KHQR payment checking, Telegram daily reports.
6. Realtime events via Laravel Reverb (new orders, payment confirmed).

Business model: shops pay a monthly subscription. Modules are enabled per tenant: core, cafe, restaurant, retail, qr_menu.

## Tech stack (do not change without asking)
- Laravel (latest stable), PHP 8.3+
- PostgreSQL, Redis
- Filament (latest stable) for /office and /admin panels
- Laravel Sanctum (device tokens for POS), Laravel Reverb (realtime), Horizon (queues), Scheduler
- Livewire (QR menu, later)
- Pest (tests), Laravel Pint (style), Larastan level 6+ (static analysis), Scramble (API docs)
- Docker + docker-compose for local dev (app, nginx, postgres, redis, queue worker, reverb, scheduler)

## Architecture rules
- Controllers are thin: validate (FormRequest) → call an Action/Service → return an API Resource.
- Business logic lives in `app/Actions` (one class per use case, e.g. `CreateOrder`, `ConfirmPayment`, `CloseShift`) and `app/Services`.
- Use DTOs in `app/Data` for data passed between layers, PHP Enums in `app/Enums` for statuses and types.
- API versioned under `app/Http/Controllers/Api/V1`, `Requests/Api/V1`, `Resources/Api/V1`. Never break v1; add v2 if needed.
- Use database transactions for anything that touches orders, payments, stock or cash.
- Consistent JSON error format: `{ "message": "...", "code": "ORDER_ALREADY_PAID", "errors": {...} }`.
- All user-facing strings translatable (Khmer `km` and English `en`).

## Non-negotiable rules
1. **Multi-tenancy:** every tenant-owned table has `tenant_id` (and `branch_id` where relevant). Use a `BelongsToTenant` trait with a global scope + automatic `tenant_id` assignment. Write tests proving tenant A can never read or write tenant B's data — via API, Filament, and policies.
2. **Money:** never use floats. Store USD as integer cents (`price_usd_cents`), KHR as integer riel (`price_khr`). Centralize all math in `app/Services/Money`. Cash KHR change rounds to the nearest 100 riel (configurable per tenant).
3. **Exchange rate:** each tenant sets its USD→KHR rate. Every order stores a snapshot of the rate used; historical reports never change when the rate changes.
4. **Idempotency / offline sync:** the POS generates order UUIDs client-side. Order creation and sync endpoints must be idempotent — re-sending the same UUID returns the existing record, never a duplicate. Accept batch uploads.
5. **Payments:** an order is marked paid only by the server after confirmation from the payment provider (webhook or status check). Never trust the client. Log every payment event in `payment_events`.
6. **Payment providers behind an interface:** `PaymentGateway` interface with `createKhqr()`, `checkStatus()`, `handleWebhook()`. Implement `FakeGateway` for local dev/tests first. Do NOT invent real KHQR/Bakong or ABA PayWay API details — when implementing a real gateway, stop and ask me for the official documentation and credentials.
7. **Time:** store UTC, display in `Asia/Phnom_Penh`. Each branch has a configurable business-day cutoff (e.g. 04:00) for daily reports and shifts.
8. **Security:** hashed staff PINs, rate-limited login/PIN/payment endpoints, per-device Sanctum tokens that can be revoked, policies on every model, audit log for voids/refunds/discounts/price overrides/cash drawer opens. Never commit secrets; keep `.env.example` updated.
9. **Tests:** every Action and API endpoint gets Pest tests. Money math, order totals, idempotency, tenancy isolation and payment confirmation must have thorough tests.

## Roles
- Platform: `super_admin` (me).
- Tenant users (log into /office with email + password): `owner`, `manager`.
- Staff (log into POS device with PIN): `manager`, `cashier`, `waiter`, `kitchen`.
- Permissions: refunds, voids, discounts above a limit, and price overrides require manager role or manager PIN approval.

## Data model (core — refine but keep the intent)
- `tenants` (name, slug, business_type, default_currency, khr_rounding, modules json, status, timezone)
- `branches` (tenant_id, name, address, phone, business_day_cutoff, receipt_header/footer)
- `users` (tenant_id nullable for super_admin, name, email, password, role)
- `staff` (tenant_id, branch_id nullable, name, pin_hash, role, active)
- `devices` (tenant_id, branch_id, name, type: pos|kitchen|customer_display, last_seen_at, token linkage)
- `exchange_rates` (tenant_id, usd_to_khr, effective_from)
- `categories` (tenant_id, name translatable, sort, active)
- `products` (tenant_id, category_id, name translatable, description, sku, barcode, price_usd_cents, price_khr nullable, image_path, track_stock, active, show_on_qr_menu)
- `product_variants` (product_id, name, price adjustments)
- `modifier_groups` (tenant_id, name, min_select, max_select, required) + pivot to products
- `modifiers` (modifier_group_id, name, price_usd_cents)
- `branch_product` (availability / sold-out per branch, price override)
- `orders` (uuid PK or unique, tenant_id, branch_id, device_id, staff_id, number, source: pos|waiter|qr, type: dine_in|takeaway|delivery, table_id nullable, status: open|sent|paid|voided|refunded, subtotal/discount/tax/service/total in cents, exchange_rate_snapshot, notes, opened_at, paid_at)
- `order_items` (order_id, product_id, variant_id, name snapshot, qty, unit_price_cents, total_cents, notes, kitchen_status)
- `order_item_modifiers` (order_item_id, modifier_id, name snapshot, price_cents)
- `payments` (order_id, method: cash|khqr|card|other, amount_usd_cents, amount_khr, tendered/change fields, status: pending|confirmed|failed|expired, provider, provider_ref, confirmed_at)
- `payment_events` (payment_id, type, payload json)
- `refunds` (order_id, amount, reason, approved_by)
- `shifts` (branch_id, device_id, opened_by, closed_by, opening_cash, expected_cash, counted_cash, variance, opened_at, closed_at)
- `cash_movements` (shift_id, type: in|out, amount, reason)
- `stock_movements` (product_id, branch_id, qty change, type, reference) — retail module
- `tables` (branch_id, name, floor, seats) — restaurant module
- `qr_codes` (branch_id, table_id nullable, code, active) — qr_menu module
- `audit_logs` (tenant_id, actor, action, subject, data json)
- `telegram_settings` (tenant_id, chat_id, enabled, report_time)
- `plans`, `subscriptions`, `invoices` — SaaS billing (later phase)

## API v1 (initial)
- `POST /api/v1/devices/pair` — pair a POS device with a code from /office, returns device token
- `POST /api/v1/staff/pin-login`, `POST /api/v1/staff/logout`
- `GET  /api/v1/bootstrap` — everything the POS needs offline: branch, settings, exchange rate, categories, products, modifiers, tables, staff list (no PIN hashes), with `updated_since` support
- `POST /api/v1/orders` — create/update order (idempotent by uuid)
- `POST /api/v1/orders/{uuid}/payments` — cash payment, or start KHQR payment (returns QR payload + expiry)
- `GET  /api/v1/payments/{id}` — payment status
- `POST /api/v1/orders/{uuid}/void`, `POST /api/v1/orders/{uuid}/refund`
- `POST /api/v1/sync` — batch upload of offline orders/payments/shift events; returns per-item results
- `POST /api/v1/shifts/open`, `POST /api/v1/shifts/{id}/close`, `POST /api/v1/shifts/{id}/cash-movements`
- `GET  /api/v1/orders` — recent orders for the device's branch
- Webhooks: `POST /webhooks/payments/{provider}` (signature verified)
Broadcast events on private channels per branch: `OrderCreated`, `OrderUpdated`, `PaymentConfirmed`.

## Filament panels
- `/office` (tenant owners/managers, tenant-scoped): dashboard (today's sales, orders, payment method split, top items), categories, products, modifiers, branches, staff, devices (pairing codes), exchange rate, orders list + detail, shifts, reports (daily, by item, by staff, by payment method, export CSV), Telegram settings, business settings, modules (read-only per plan).
- `/admin` (super_admin): tenants (create, suspend, modules), users, plans, subscriptions, usage stats, impersonate/support tools.
- Theme Filament with our design tokens (colors, font supporting Khmer, e.g. Kantumruy Pro / Noto Sans Khmer).

## Workflow for you (Claude Code)
- Before each phase: read the current code, then give me a short plan (files to create/change, migrations, tests). Wait for my OK on big decisions.
- Work in small, focused steps. After each step: run `./vendor/bin/pint`, `./vendor/bin/phpstan analyse`, and `php artisan test`; fix failures before moving on.
- Use Conventional Commits (`feat:`, `fix:`, `chore:`, `test:`, `refactor:`). Suggest a commit after each completed step.
- Never modify existing migrations that may have run in production — create new ones.
- Do not add new packages without telling me why.
- If something is ambiguous or touches payments, money, or security, ask instead of guessing.
- Keep `README.md` (setup in under 5 minutes), `.env.example`, and `docs/` updated.

## Phases
### Phase 0 — Foundation
- Laravel project, Docker setup (app, nginx, postgres, redis, queue, reverb, scheduler), `.env.example`
- Pest, Pint, Larastan, Scramble configured; GitHub Actions CI (pint check, phpstan, tests) on PRs
- Base structure: Actions, Data, Enums, Services/Money, BelongsToTenant trait, JSON error handler, API v1 routing
- Acceptance: `docker compose up` runs everything; CI green; a sample test passes.

### Phase 1 — Tenancy, auth, catalog
- Tenants, branches, users, staff, devices, exchange rates; device pairing + Sanctum device tokens; staff PIN login
- Categories, products, variants, modifier groups/modifiers, branch availability
- Filament /office: manage the above; /admin: manage tenants
- `GET /api/v1/bootstrap`
- DemoCafeSeeder: a Phnom Penh café with Khmer + English items, modifiers (size, sugar %, ice, toppings), USD/KHR prices
- Acceptance: tenancy isolation tests pass; a paired device can fetch bootstrap data.

### Phase 2 — Orders, cash payments, shifts
- Order creation (idempotent), totals/discounts via Money service, cash payment with USD/KHR change, voids/refunds with approval + audit log, shifts and cash movements, `POST /api/v1/sync`
- Acceptance: tests for totals, rounding, idempotency, shift variance.

### Phase 3 — KHQR payments
- PaymentGateway interface + FakeGateway, payment lifecycle (pending → confirmed/failed/expired), CheckKhqrPayment job (polling fallback), webhook endpoint with signature check, `PaymentConfirmed` broadcast
- Then ask me for official provider docs to implement the real gateway.

### Phase 4 — Reports & Telegram
- Office dashboard + reports, CSV export, scheduled Telegram daily summary per branch.

### Phase 5 — Later (do not start until asked)
- QR menu (Livewire), kitchen tickets, tables, retail stock, SaaS billing, CamInvoice e-invoicing readiness.
