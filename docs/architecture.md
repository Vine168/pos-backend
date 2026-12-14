# Architecture

## Request flow

```
Route (routes/api/v1.php)
  → FormRequest (validation)            app/Http/Requests/Api/V1
  → Action / Service (business logic)   app/Actions, app/Services
  → API Resource (response shape)       app/Http/Resources/Api/V1
```

Controllers stay thin. Data crossing layers uses readonly DTOs in `app/Data`
(plain PHP `final readonly class`, no package). Statuses and types are PHP enums in `app/Enums`.
Anything that touches orders, payments, stock or cash runs inside a database transaction.

## Multi-tenancy

Every tenant-owned table has `tenant_id` (and `branch_id` where relevant) and its model uses
`App\Models\Concerns\BelongsToTenant`.

- **Context** — `App\Services\Tenancy\TenantContext` holds the current tenant id. Authentication
  middleware sets it (device token / office user — Phase 1). It is stored as *hidden* Laravel
  Context data, so jobs dispatched during a request run for the same tenant.
- **Reads** — `TenantScope` adds `where tenant_id = ?` to every Eloquent query. With no tenant
  in context it throws `MissingTenantContextException` (fail closed): forgetting to set the
  tenant can never return another shop's data.
- **Writes** — on create, `tenant_id` is filled from the context; an explicit different value is
  refused. Updates and deletes of a row owned by another tenant are refused, and `tenant_id` can
  never change (`TenantMismatchException`).
- **Bypass** — platform code (super_admin panel, cross-tenant jobs) wraps work in
  `TenantContext::withoutTenancy(fn () => …)`. The bypass is local to the process, never
  propagates to jobs, and creating rows under it requires an explicit `tenant_id`.
  Do not use `withoutGlobalScope(TenantScope::class)` or raw `DB::table()` for tenant data.
- `TenantContext::run($tenantId, fn () => …)` runs code as a given tenant and restores the previous one.

Isolation is proven in `tests/Feature/Tenancy/BelongsToTenantTest.php`; API, Filament and policy
isolation tests are added with those features.

## Money

All arithmetic lives in `app/Services/Money`. No floats anywhere.

| Concept | Storage |
| --- | --- |
| USD | integer cents (`price_usd_cents`) |
| KHR | integer riel (`price_khr`) |
| Exchange rate | integer riel per USD (`ExchangeRate`, e.g. 4100), snapshotted on every order |
| Percentages | integer basis points (10% = 1000) |

- `Money::usdCentsToKhr()` / `khrToUsdCents()` convert and round to the whole riel / cent.
- `KhrRounding` is the shop rule (unit ៛1 / 100 / 500 / 1,000, mode half-up / up / down,
  default ៛100 half-up) applied for display and cash change.
- `Money::divide()` rounding is symmetric around zero, so a refund mirrors its sale exactly.
- `Money::allocate()` splits an amount by weights with the parts always summing to the total.
- `add` / `multiply` / `sum` throw `OverflowException` rather than silently becoming floats.
- `MoneyFormatter` renders the design spec format: `$3.50 · ៛14,000`, negatives `−$1.00`.

### Orders and payments

- `OrderCalculator` is the only place order totals are computed: subtotal → order discount
  (spread over lines with `allocate`) → service charge → tax (inclusive or on top) → total,
  then `total_khr` at the order's rate and riel rounding.
- Each order snapshots the exchange rate in effect when it was opened, the riel rounding, tax
  and service charge, so reports never change when settings do.
- `CashTender` settles cash tendered in USD and/or KHR: the riel owed is the rounded riel price
  the customer sees; change is in riel unless the cashier gives some in dollars.
- `ShiftCash` works out the cash expected in a drawer per currency.
- Orders, items, payments, refunds, shifts and cash movements use **UUIDs made by the POS**,
  which double as idempotency keys (`app/Services/Pos/ClientIds.php`).

### Payment gateways

- `app/Services/Payments/PaymentGateway.php` is the provider contract; `PaymentGateways` picks
  enabled ones from `config/payments.php`. Only `FakeGateway` exists (development / tests).
- `CreateKhqrPayment` creates a pending payment and asks the gateway for a QR;
  `ApplyGatewayResult` is the only place a provider-backed payment changes status (webhook,
  status check or expiry), idempotently, under row locks.
- Webhooks: `routes/webhooks.php` → `PaymentWebhookController` (signature checked by the
  gateway, payment found across tenants, then handled inside its tenant).

### Phase 5 domains

- **Pricing** is shared: `LinePricer` (catalog price + variant + options, branch overrides,
  no client prices) serves the POS (`SaveOrder`) and the QR menu (`PlaceQrOrder`);
  `OrderNumbers` gives per-branch daily numbers.
- **Kitchen**: `KitchenTickets` (read) and `UpdateKitchenStatus` (line status, no order version
  bump); sent lines are locked in `SaveOrder` (removal = audited item void with a manager).
- **QR menu**: `App\Livewire\QrMenu` resolves the tenant from the locked QR code on every
  request; `QrMenuCatalog` builds the public menu.
- **Stock**: `StockLedger` is the only writer of `stock_levels` (row lock + ledger line);
  `DeductStockForOrder` runs inside the payment transaction when an order becomes paid.
- **Billing**: `App\Actions\Billing\*` (start, change plan, run billing, mark paid, void),
  `UpdateSubscriptionStanding` (past due / suspended), `PlanLimits`; the
  `RestrictSuspendedOffice` middleware keeps a billing-suspended owner on the subscription page.
- **Tax documents**: `IssueTaxDocument` (receipts, tax invoices, credit notes; gap-free
  numbers; immutable `TaxDocument`), `EInvoiceSubmitter` contract (null driver) and the
  `SubmitTaxDocument` job.

### Real-time

`app/Events/BranchBroadcast.php` events go to `private-tenant.{tenant}.branch.{branch}` after
commit; channel rules in `routes/channels.php`, device auth at `/api/v1/broadcasting/auth`.

## Errors

Every error on `api/*` and `webhooks/*` (or any request expecting JSON) is rendered by
`App\Exceptions\ApiExceptionRenderer` as:

```json
{ "message": "Human readable, translated", "code": "ORDER_ALREADY_PAID", "errors": { "field": ["..."] } }
```

`errors` is always present (empty object when there are no field errors). Framework errors get a
generic translated message so model names, SQL or stack traces never leak; a `debug` key is added
only when `APP_DEBUG=true`. Expected business errors throw `App\Exceptions\ApiException` (or a
subclass) with an `App\Enums\ErrorCode`. See [error-codes.md](error-codes.md).

## Languages and time

- API responses use `Accept-Language` (`km` or `en`, default `en`); `Content-Language` echoes it.
  Strings live in `lang/en` and `lang/km`.
- Everything is stored in UTC (`app.timezone`). `app.display_timezone` (`Asia/Phnom_Penh`) is the
  default for display and business days; branches get their own business-day cutoff in Phase 1.

## Infrastructure

PostgreSQL (data), Redis (cache, sessions, queues), Horizon (queue workers), Reverb (websockets),
the scheduler (`schedule:work`). Sanctum issues per-device tokens (Phase 1). Scramble generates
OpenAPI docs for `/api/v1` at `/docs/api` (local environment only by default).
