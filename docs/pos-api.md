# POS API flows (v1)

Field-level docs: Scramble at `/docs/api`. Every request below sends the device token
(`Authorization: Bearer …`) and, except pairing and PIN login, the staff session
(`X-Staff-Token`). Amounts are integers: USD cents, whole riel.

## Start of day

1. `POST /api/v1/devices/pair` with the code from the back office → device token.
   *Or* set the device up with an owner / manager sign-in (no code needed):
   `POST /api/v1/devices/setup/sign-in` `{login, password}` (phone or email) → `setup_token`
   (single use, 15 min) and the branches with their device counts; then
   `POST /api/v1/devices/setup` `{setup_token, branch_id, type: pos|kitchen|customer_display|waiter, name}`
   → device token, like pairing. 5 wrong passwords pause that login for 5 minutes
   (`INVALID_LOGIN` with `errors.attempts_left`, then `LOGIN_LOCKED`).
2. `GET /api/v1/bootstrap` → settings, rate, catalog, staff (store for offline use).
3. `POST /api/v1/staff/pin-login` `{staff_id, pin}` → `staff_token`.
4. `POST /api/v1/shifts` `{id, opening_cash_usd_cents, opening_cash_khr}`.

## A sale

1. `POST /api/v1/orders` `{id, type, items: [{id, product_id, variant_id?, qty, modifier_ids?}], discount?}`
   → 201 with server totals (`total_usd_cents`, `total_khr`, `due_*`) and `version`.
   Send the whole order again (same `id`, plus `version`) to change it; `send_to_kitchen: true` sends it.
2. `POST /api/v1/orders/{id}/payments`
   - cash: `{id, method: "cash", tendered_usd_cents?, tendered_khr?, change_usd_cents?}`
   - card / other: `{id, method, amount_usd_cents, reference?}`
   → payment (`change_khr`, `mixed_change`) and the updated order (`status: "paid"` when covered).

## KHQR

1. `POST /api/v1/orders/{id}/payments` `{id, method: "khqr", currency: "usd" | "khr"}` → `pending`
   payment with `qr_payload` (render it as a QR) and `expires_at`. It charges everything left to pay.
2. Wait for `payment.confirmed` on the branch channel, or poll `GET /api/v1/payments/{id}`;
   `POST /api/v1/payments/{id}/check` asks the provider right away. The server alone confirms.
3. Expired or failed? Create a new KHQR payment (new `id`) or take cash.

Development: the `fake` gateway's codes cannot be paid by a bank app. Settle one with
`php artisan pos:fake-pay {payment-id}` (or `--fail`).

## Tables (restaurant module)

`GET /api/v1/tables` → tables with `open_orders` (open or sent). Put `table_id` on an order to seat it;
the table frees up when its orders are paid or voided.

## Kitchen

`GET /api/v1/kitchen/tickets` → tickets (`order_id`, `display_number`, `table`, `items` with `qty`,
`modifiers`, `notes`, `kitchen_status`). `POST /api/v1/kitchen/items/status` `{item_ids: [...], status}` with
`preparing`, `ready`, `served` (or `sent` to undo). Device token only. Refetch on `order.created`, `order.updated`,
`kitchen.updated`. On the POS, a sent line can only be removed or reduced, with a manager (`approval`).

## QR menu orders

Customers order at `/m/{code}` (QR menu module). Their orders arrive as `order.created` with
`source: "qr"` (and `table_id`), status `open`, no device or staff. List them with
`GET /api/v1/orders?source=qr`; to accept one, save it like any order (same `id`, `version`, its lines)
with `send_to_kitchen: true`, or void it.

## Stock (retail module)

`GET /api/v1/stock` (and `stock` in the bootstrap) → `[{product_id, variant_id, qty, low_stock_threshold, low}]` for
the branch. Stock goes down by itself when an order is paid; receiving and counts are done in the office.

## Receipts and tax invoices

`POST /api/v1/orders/{id}/tax-documents` `{buyer?: {name, vat_tin?, address?, phone?}}` for a paid order →
201 with the document (`type`: `receipt`, or `invoice` when `buyer.vat_tin` is given), `number`, seller, buyer,
`lines`, totals and `exchange_rate` — everything needed to print it. Once per order (200 with the same document
afterwards). `GET /api/v1/orders/{id}/tax-documents` also lists credit notes, which refunds create by themselves.

## Real-time

Connect to Reverb (Pusher protocol) and subscribe to `private-tenant.{tenant_id}.branch.{branch_id}`,
authorising at `POST /api/v1/broadcasting/auth` with the device token. Events: `order.created`,
`order.updated`, `payment.confirmed`, `kitchen.updated` (small payloads: fetch the order if you need lines).

## Corrections (need a manager: signed in, or `approval: {staff_id, pin}`)

- Price override: an item with `unit_price_usd_cents` and `price_override: true`.
- Discount above the cashier limit.
- `POST /api/v1/orders/{id}/void` `{reason}` — unpaid orders only.
- `POST /api/v1/orders/{id}/move-items` `{item_ids[], target_order_id | new_order_id, table_id?, version?}` —
  merge tables or split a bill by item (restaurant module). Whole lines move with their prices and
  kitchen progress; both orders must be unpaid and without a discount. An emptied order is closed
  as voided. Online only (not a sync op). Returns `{data: source, target}`.
- `POST /api/v1/orders/{id}/refunds` `{id, amount_usd_cents, reason, method?: cash|other, currency?: usd|khr}`.

## Drawer

- `GET /api/v1/shifts/current` — expected cash right now.
- `POST /api/v1/shifts/{id}/cash-movements` `{id, type: in|out, amount_usd_cents, amount_khr, reason}`.
- `POST /api/v1/drawer-open` `{reason}` — drawer opened without a sale (audited).
- `POST /api/v1/shifts/{id}/close` `{counted_cash_usd_cents, counted_cash_khr, variance_note?}`.

## Offline

Queue the same bodies while offline and send them with `POST /api/v1/sync`:

```json
{ "operations": [
  { "op": "shift.open", "data": { "id": "…", "opening_cash_usd_cents": 2000, "opening_cash_khr": 0 } },
  { "op": "order.save", "data": { "id": "…", "opened_at": "2026-12-14T03:10:00Z", "items": [] } },
  { "op": "payment.create", "order_id": "…", "data": { "id": "…", "method": "cash", "tendered_usd_cents": 500 } }
] }
```

KHQR cannot be queued offline (`PAYMENT_METHOD_NOT_SUPPORTED`).

Ops: `order.save`, `order.void`, `payment.create`, `refund.create`, `shift.open`, `shift.close`,
`cash_movement.create`. The response has one result per operation
(`status`, and `code` / `message` / `errors` on failure). Resending a batch is safe.
