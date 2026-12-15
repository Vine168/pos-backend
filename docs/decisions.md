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

## Phase 1 (2026-12-14)

1. **Devices authenticate with Sanctum tokens; staff act through a PIN session** on that device
   (`X-Staff-Token`, stored as a SHA-256 hash). One staff session per device.
2. **PINs need not be unique**: the POS shows the staff list from bootstrap and sends the chosen
   `staff_id` with the PIN. Wrong PINs and unknown staff get the same answer (`INVALID_PIN`).
   5 wrong PINs lock that staff member for 5 minutes (`config/pos.php`).
3. **Back office**: `/office` (shop owners and managers, tenant-scoped) and `/admin`
   (super admins, no tenancy). Demo data: `php artisan db:seed` — see README.

## Phase 2 (2026-12-14)

1. **Client prices are never trusted.** The server prices each new line from the catalog
   (branch price + variant + options). A different `unit_price_usd_cents` is refused
   (`PRICE_MISMATCH`) unless it is an explicit `price_override`, which needs a manager.
   Lines already on an order keep their price when the menu changes.
   ⚠️ *To confirm:* orders taken **offline at an old price** are refused on sync until the
   POS re-sends them as an approved override (or at the new price). Accepting stale prices
   automatically would let a client claim any price by back-dating `opened_at`.
2. **Manager approval** = the signed-in staff member is a manager, or `approval: {staff_id, pin}`
   of a manager of the branch. Wrong approval PINs count towards that manager's lockout.
   Needed for: voids, refunds, price overrides, discounts above the shop's cashier limit
   (default 10%). All of these, plus shift open/close, cash in/out and "no sale" drawer opens,
   are in the audit log.
3. **Partial payments are allowed** (split cash + card). An order becomes `paid` once confirmed
   payments cover the total; an order with any payment can no longer be edited, only refunded.
4. **Card / other payments are recorded as confirmed by the cashier** (external terminal,
   bank transfer) with an optional reference. KHQR is refused here and comes in Phase 3
   through a gateway, confirmed only by the provider.
5. **Cash change is given in riel by default**, at the shop's riel rounding; `change_usd_cents`
   lets the cashier give whole dollars, and the API suggests a `mixed_change` ($ + ៛).
6. **Shift close**: difference per currency, plus a total in USD at today's rate. A note is
   required above $1 (`POS_VARIANCE_NOTE_THRESHOLD_USD_CENTS`). Cash out does not need a
   manager (audited only). ⚠️ *To confirm* if pay-outs should need approval.
7. **Order numbers** restart at 1 each business day per branch (`#001`); the business day ends
   at the branch cutoff (default 04:00 local time).
8. **Offline sync** (`POST /sync`) replays queued operations in order; each runs on its own and
   returns its own status, and resending a batch is safe (every id is a client UUID).

## Phase 3 (2026-12-14)

1. **No real provider yet.** `PaymentGateway` (`createKhqr`, `checkStatus`, `handleWebhook`) has
   one implementation, `FakeGateway`, for development and tests. Its QR payload is a readable
   `FAKE-KHQR|…` string, not EMV/KHQR, and nothing in it copies a real provider's API.
   ~~⚠️ Needed from the owner before Bakong/KHQR or ABA PayWay: the official API documentation,
   sandbox credentials, the webhook signature scheme, and the merchant account details.~~
   Done: ABA PayWay, see "ABA PayWay KHQR" below.
2. **Only the server confirms provider payments**, from a verified webhook or by asking the
   provider (`CheckKhqrPayment` polls every 5 s until the QR expires, plus `POST /payments/{id}/check`).
   The POS is never trusted to say a KHQR was paid.
3. **A KHQR charges everything left to pay**, in USD or in riel at the rounded riel price.
   Amount and currency reported by the provider must match, or the payment is marked failed
   and audited (`payment.amount_mismatch`).
4. **Money is never ignored**: a confirmation that arrives after the QR expired, or for an order
   already paid or voided (e.g. the customer paid cash, then scanned the old QR), is still
   recorded and flagged as `payment.received_needs_review` for a person to refund.
   ⚠️ *To confirm:* whether such over-payments should be refunded automatically once a real
   gateway supports refunds.
5. **Real-time** events go to the private channel `tenant.{tenant}.branch.{branch}`
   (`order.created`, `order.updated`, `payment.confirmed`) after the transaction commits, with
   small plain payloads. Devices authorise at `POST /api/v1/broadcasting/auth` with their token;
   a device can join only its own branch channel.
6. **Webhooks** are at `POST /webhooks/payments/{provider}`, rate-limited per IP (600/min),
   signature checked before anything is read; unknown references get `200` and are logged.

## Phase 4 (2026-12-14)

1. **Sales = paid or refunded orders**, by business date (branch cutoff). Refunds are counted on
   the order's business day, so a day's net sales stay put once it is closed.
   ⚠️ *To confirm:* some shops count refunds on the day they are given instead.
2. **Reports** (`/office/reports`): summary, daily, by item (line snapshot names), by staff, by
   payment method, each downloadable as CSV (UTF-8 with BOM for Excel; dollars as `12.50`).
   Dashboard: today's net sales, orders, average order, open shifts; last 7 days chart.
   "Today" on shop-wide screens uses the shop time zone with the 04:00 cutoff.
3. **Telegram**: one platform bot (`TELEGRAM_BOT_TOKEN`); each branch sets a chat id and a local
   time (default 22:00). The scheduler checks every 5 minutes, claims the business date so a
   summary is sent once, and releases it if sending fails for good. A time after midnight but
   before the cutoff summarises the business day that just ended. The token never appears in
   errors. ⚠️ *To confirm:* per-shop bots instead of one platform bot.

## Phase 5 (2026-12-14)

1. **Tables** (restaurant module): `dining_tables` per branch (name unique per branch, floor,
   seats, sort). An order may carry `table_id`; it must be an active table of the device's
   branch, otherwise `TABLE_NOT_FOUND`. Several open orders may sit on one table (split bills).
   `GET /api/v1/tables` is the floor view: each table with its open/sent orders. Tables come in
   the bootstrap only when the module is on. Office: Shop › Tables.
2. **Kitchen tickets**: `GET /api/v1/kitchen/tickets` (device token only: kitchen tablets need
   no PIN) lists orders with lines sent and not served, oldest first, without prices. Voided and
   refunded orders drop off; paid ones stay until served (pay-first cafés). Lines sent more than
   `POS_KITCHEN_TICKET_HOURS` (12) ago are hidden. `POST /api/v1/kitchen/items/status` moves lines
   between sent, preparing, ready and served (any direction, to undo a mis-tap); it does not
   change the order version, and broadcasts `kitchen.updated`. No module needed.
3. **Sent lines are locked.** A line with the kitchen cannot change product, variant, options,
   notes or price, nor grow (`ITEM_ALREADY_SENT`: add a new line). Removing it or lowering its qty
   is an item void: it needs a manager and writes `order.item_voided` to the audit log.
4. **QR menu** (qr_menu module): Livewire page at `/m/{code}`. A code belongs to a branch, or
   to one of its tables (restaurant module); it is 20 random characters, the only secret in the
   link, and "New code" in the office retires a printed sticker. The menu lists active products
   with *show on QR menu*, available at the branch, at branch prices, with dollar and riel prices
   (today's rate, shop rounding), in Khmer or English. The page only sends a wish list (product,
   variant, options, qty, notes): the server prices everything (`LinePricer`, shared with the
   POS; no price override, no discount) and creates an **open** order with source `qr`, on the
   code's table, without a device, staff or shift. Staff see it (`order.created`,
   `GET /orders?source=qr`), check it and send it to the kitchen; payment is taken by staff.
   Limits: 5 orders per visitor IP and 30 per code per 10 minutes, 30 lines, 20 per line; 60 page
   views a minute per IP. The customer sees the progress of their orders (this browser session,
   12 hours). ⚠️ *To confirm:* QR orders wait for staff (no direct kitchen send) and there is no
   online payment on the QR page (it would need the real KHQR gateway).
5. **Retail stock** (retail module): whole units per branch, per product or variant, for products
   with *track stock*. `stock_movements` is an append-only ledger (sale, receive, adjust, count,
   return) with the quantity after each move; `stock_levels` is changed only by `StockLedger`,
   which locks the row. Stock goes down when an order becomes **paid** (cash/card or KHQR
   confirmation), in the same transaction, once per order; it may go below zero (selling what
   was not received yet is shown in red, not refused). Office: receive (optional unit cost), count
   (set to what was counted), adjust (± with a required note), customer return, low-stock
   threshold per item (badge, filter, and a list in the Telegram summary). POS: `stock` in the
   bootstrap and `GET /api/v1/stock`. ⚠️ *To confirm:* refunds are amounts, not lines, so they
   do not put items back automatically: the office records a *customer return*. Selling below
   zero is allowed.
6. **SaaS billing** (`/admin`): plans (price per month or year in USD cents, modules, max
   branches / devices, free-trial days), one subscription per shop, and the platform's invoices
   to shops (`SUB-000123`, one per period, dated on the period start, due after
   `BILLING_INVOICE_DUE_DAYS` = 7). **No online collection**: shops pay by bank transfer / ABA /
   cash and an admin marks the invoice paid (method, reference, date; audited) or voids it.
   `pos:run-billing` runs daily at 00:30 Phnom Penh: renews periods (catching up missed days),
   ends trials, cancels at period end when asked; an unpaid invoice past its due date makes the
   subscription *past due*, and after `BILLING_GRACE_DAYS` (7) more the shop is **suspended**
   (POS devices stop). Paying reactivates a shop suspended for billing (never one an admin
   suspended by hand). While suspended for billing the **owner** can still sign in to the office,
   but only to *Shop › Subscription* (plan, usage, invoices, `BILLING_PAYMENT_INSTRUCTIONS`).
   Starting or changing a plan sets the shop's modules to the plan's now; the new price applies
   from the next invoice (**no proration**). Device and branch limits are checked when a device or
   branch is added in the office and when a removed device is paired again; shops without a
   subscription have no limits. Free plans get no invoices.
   ⚠️ *To confirm:* plan prices and limits (none are seeded — create them in /admin › Plans),
   7 + 7 days due/grace, no proration, no VAT on the platform's invoices yet, and the payment
   instructions text.
7. **E-invoicing readiness (CamInvoice)** — no GDT/CamInvoice API is guessed. In place:
   the shop's tax identity (VAT TIN, registered name km/en, address — Business settings);
   **tax documents**: a *receipt*, or a *tax invoice* when the customer gives a VAT TIN (the shop
   must have its own), issued for a paid order once (`POST /api/v1/orders/{id}/tax-documents`,
   or *Issue receipt / tax invoice* on the office order page), and a *credit note* for each refund
   of a documented sale (VAT share in proportion, via `Money`). Numbers are gap-free per shop and
   type (`RCT-000001`, `INV-…`, `CN-…`, taken inside the transaction); seller, buyer, lines,
   totals, rate and VAT are snapshotted; documents are **immutable** (only the e-invoicing state
   may change; delete is refused). Bilingual print view at `/print/tax-documents/{id}`.
   `EInvoiceSubmitter` (driver `EINVOICE_DRIVER`, only `none` exists) receives each document
   through the queued `SubmitTaxDocument` job (retries, then *failed*).
   ⚠️ *Needs from you:* the official CamInvoice documentation and credentials before a real
   driver is written; confirm the document layout and numbering against GDT rules, and whether
   every sale must get a receipt automatically (today it is on request).

## Onboarding (2026-12-14)

Built from the ONB-* boards of `pos-design-handoff`.

1. **Self sign-up with a phone number** (`/office/register`): name, Cambodian mobile number
   (+855, stored in E.164), a 6-digit one-time code, and a password. The board has no password
   field; one was added because the sign-in board signs in with phone + password.
   Codes: only an HMAC is stored, 10 minutes, single use, 5 wrong tries burn a code, a new code
   every 60 s, at most 5 per number and 20 per IP an hour (`OTP_*` in `.env`).
   ~~⚠️ Needed from you: an SMS provider (and whether to send codes by Telegram).~~ Telegram
   codes are built (Telegram Gateway, see "One-time codes: Telegram Gateway" below); SMS still
   waits for a provider. Before that, only the
   development driver `OTP_DRIVER=log` existed (writes codes to the log, refuses to run in
   production). Until a real sender exists, sign-up shows "not open yet" in production and
   the Telegram options are hidden.
2. **A new shop starts in the setup wizard** (`/office/setup`, owner only): business type
   (switches modules on, within the plan), shop details, currency & rate, KHQR, starter
   products, printers, QR menu. KHQR, printer and QR menu can be skipped. Shops created by an
   admin or before this change are marked set up. `POS_SIGNUP_PLAN` names the plan a new shop
   starts the free trial of (none = no subscription until an admin sets one).
3. **KHQR details are only stored** (method, account ID, name shown, currencies, QR expiry).
   The board's "$0.01 test payment" needs the real gateway, so it is not shown; a note says
   payments start once the account is connected.
4. **Starter menus** (café 24 items, restaurant 18, mini-mart 18) with sizes and modifier groups;
   only kept items are created, once. Khmer names need a native review. "Import from Excel"
   points to the product import in the back office.
5. **Printers** are records per branch (name, IP, 58/80 mm, receipts / kitchen / both, auto
   print). The board's Bluetooth search is not possible from a web page: devices print through
   their own print dialog, so printers here are for reference.
6. **QR menu step**: turns the module on at the first branch, makes "Table 1…N" codes (and
   dining tables in a restaurant) plus an optional counter code. "Accept automatically" sends
   QR orders straight to the kitchen (`qr_settings.accept_mode = auto`). "Pay now by KHQR" is
   shown disabled until the real gateway exists.
7. **Owner sign-in** (`/office/login`): phone or email + password; 5 wrong passwords for one
   login pause it for 5 minutes (`POS_LOGIN_*`). "Sign in with a Telegram code" and password
   reset by phone code use the same one-time codes.
8. **Device setup by sign-in** (ONB-Device): an owner or manager signs in on the device, picks
   the branch, the device type (now also `waiter`) and a name. Pairing codes still work.
9. **The design is light only**: dark mode is off in /office and /admin.


## Back office shell and dashboard (2026-12-14)

- The office sidebar follows BO-Dashboard: Home, Sales & reports, Products & menu, Inventory, Staff & roles, Branches & devices, Settings. Each section except Home and Staff is a Filament cluster; its pages show as tabs (Settings: a side list). URLs moved with it, e.g. `/office/menu/products`, `/office/settings/business`.
- The branch picked in the sidebar is kept in the session (`office.branch_id`) and only ever read inside tenancy, so an id from another shop counts as "all branches".
- Dashboard "today" compares with the same weekday last week; 7 and 30 days compare with the period before. A device unheard from for 10 minutes counts as offline.
- Cash paid in riel is valued at each sale's own rate when the payment split is shown.
- Gross margin = (net sales − recipe cost of what sold) ÷ net sales. Recipe cost is what paid orders took out of stock, at each stock item's cost then. It shows "—" until something sold has a recipe. ⚠️ Items without a recipe count as costing nothing, and refunds don't put ingredients back, so the figure is only as good as the recipes.
- The boards' chart teal and amber were not in tokens.json; they are now `chart.teal` / `chart.amber` in board-colors.json (both repos).

## Ingredient inventory (2026-12-14)

- ⚠️ **Added next to product stock, not in place of it.** BO-Inventory counts ingredients and packaging (milk in L, pearls in kg, cups in pcs), which the product-level stock (retail module) cannot. New tables: `stock_items`, `stock_item_levels` (per branch), `stock_item_movements` (ledger), `stock_adjustments`, `suppliers`, `purchase_orders` (+ lines) and `recipe_lines`. The old "Stock levels / Stock movements" pages stay for retail shops as "Product stock" and "Product stock history".
- Inventory is part of every plan (no module check); only product stock needs the retail module.
- Quantities are whole base units (ml, g, pcs, can …); ml and g show as L and kg from 1,000. Costs are per display unit (per L, per kg), as suppliers quote them. A stock item's unit can't change after it is made.
- A paid order takes its recipes out of stock once (inside the payment transaction, like product stock). A size uses its own recipe lines if it has any, else the lines for every size. Stock may go below zero (sold before counted).
- "Lasts" = on hand ÷ the last 14 days' average daily use. "Expiring" uses one "soonest expiry on hand" date per item and branch, set from the row menu. Stock value is at the last purchase cost.
- Adjustments: received (adds), waste and staff use (take away), count (sets to what was counted), move to branch (out here, in there; worth $0 overall). The board's "shows in Reports → Waste" is left out: there is no waste report yet.
- Purchase orders: numbered per shop (PO-0001), draft → sent → received, or cancelled. "New purchase order" fills in the supplier's items below the reorder point, topped up to twice the reorder point and rounded up to whole L/kg/pcs. Receiving takes the counted quantity and price per line; the price becomes the item's cost.
- ⚠️ **Sending to the supplier is not automatic.** The page shows the message, a Copy button and "Open Telegram chat" (a t.me link to the supplier's username); the owner then taps "Mark as sent". Sending through the shop's Telegram bot would need the supplier to start the bot first. Say if you want that.
- Items can now be kept off kitchen tickets (`send_to_kitchen`) and off the customer display (`show_on_customer_display`); "Sold out today" (`branch_product.sold_out_until`) is cleared every 5 minutes by `pos:clear-sold-out` once the time passes. The switches are edited on BO-Product-Edit (next).

## Item editing (BO-Product-Edit, 2026-12-14)

- Sizes are entered at their full price (Medium $2.25, Large $2.75). They are still stored as before: the cheapest size becomes the item price and the others keep the difference, so the POS, sync and orders are unchanged. Changing a dollar price clears a fixed riel price for it.
- The Chinese name (`name.zh`) is stored for the QR menu; English shows when it is empty.
- The recipe has lines for every size and lines for one size; a size with its own lines uses only those.
- Branches: a switch and an optional price per branch. The branch price replaces the cheapest size's price; the other sizes add the same difference.
- "Sold out today" applies to every branch and turns back on when each branch's business day ends (its cutoff, 04:00 by default). The board says "at midnight"; the business day is what the rest of the app uses.
- Duplicate copies sizes, modifier groups, recipe and branch prices, without barcode/SKU, and keeps the copy hidden until it is turned on.
- The board's unsaved bar names the change ("Large price $2.50 → $2.75"); here the Save / Discard bar is always shown at the bottom, without the summary.

## Categories & modifiers (BO-Menu-Structure, 2026-12-14)

- New `modifiers.is_default` (new migration): the shop's default option is picked already when the POS sheet opens ("shop default 70%" on POS-Modifiers). A group can have at most as many defaults as it allows picks. The API sends `is_default` (bootstrap) and `default` (QR menu catalog).
- "Customer must pick" offers four choices that set the old min / max / required columns: Exactly 1, Optional up to 1, Optional several (up to N), At least 1 (up to N).
- Options are edited inline on the group (name, Khmer, extra price, default, drag to reorder). The POS sheet now shows groups in the item's own order instead of the groups' global order.

## Staff & roles (BO-Staff, 2026-12-14)

- ⚠️ **The permission table on BO-Staff is now enforced, not just shown.** Before this, every role could do almost everything on the till. Now:
  - Kitchen staff can't sign in on a till; the POS lock screen hides them. They are meant for the kitchen screen only.
  - Waiters can still give discounts and refunds, but each one needs a manager PIN. The board says "No"; a manager PIN matches how refunds already worked.
  - Only managers, cashiers and the owner can close a shift.
  - Staff & roles and Billing in the back office are owner-only. Managers no longer see them.
- The board's "Open drawer without a sale" row is left out because there is no such action in the app. "Custom role" and an "Invited" status are not built: staff are added with a PIN, not invited by email.
- "Last active" is the latest POS session activity for that person.

## Branches & devices (BO-Branches, 2026-12-15)

- One page, as on the board: a card per branch, then devices, then printers. The separate Devices tab is gone (old link /office/branches/devices); the dashboard's "device offline" alert now opens this page.
- New `branches.opening_hours` (new migration): open / close per weekday, a day can be closed, and a close before the open time runs past midnight. No hours means the branch never closes. The card shows today's hours. The QR menu's "shop closed" state (QR-Edge-2) will use them.
- Devices: "Hardware" is read from what the app sent when it was paired (system from the browser + app version), e.g. "Android 13 · v2.4.1"; the exact model ("Sunmi T2s") is not known to a web app. Online = a request in the last 10 minutes. Removed devices are no longer listed (they don't count on the plan). Adding a device shows its pairing code right away.
- ⚠️ **Printers show "In use" / "Off", not "Ready" / "Out of paper", and there is no "Test all".** Devices print through their own print dialog, so the server can't see a printer or send it a test page. Printers can now be added, edited and removed here (before: only in the setup wizard).
- The board's "4 sales queued" on an offline device is not shown: a device only reports when it is online.

## Settings (BO-Settings, BO-Settings-More, 2026-12-15)

- One Settings page with a section per topic (Business info, Tax & VAT, Currency & rate, Payments & KHQR, Telegram reports, Language, Modules). The settings menu jumps to each section and follows the scroll. Receipt template, QR menu ordering and Subscription & billing stay their own pages in the same menu. The Exchange rates list is reached from "History" next to the rate. The Telegram summaries list is gone: chats are edited in their section.
- Tax & VAT: turning "Charge VAT" off sets the VAT rate to 0, and turning the service charge off sets it to 0. The board says the service charge is "not on take away", but it applies to every order (as before). Say if take-away should be exempt.
- Currency: one rate for the whole shop. The board's "Apply to: All branches" is left out because rates are not per branch. A changed rate is saved as a new rate from now, as before. The preview uses the first item priced in dollars only.
- ⚠️ **KHQR: "Connected" is shown as "Details saved"**, with the existing note that payments start once the account is connected on our side. There is no "$0.01 test" (no live gateway). "Disconnect" clears the saved details.
- Telegram: each chat can include or leave out the comparison with the same day last week (new), low stock (now ingredients too), shift cash differences over $1, and refunds & voids. New: a message goes out the moment a shift closes more than $1 off, if that chat has it on. All parts are on by default; the board shows refunds off.
- Language: new back office default (a person's own choice still wins), receipt language and which product name shows first. They are saved now; receipts use them with BO-Receipt.
- ~~⚠️ **Modules are shown read-only** (On / Off).~~ (owners now add priced add-ons themselves, see Follow-ups › Module add-ons) The board has switches with monthly prices, but plans have no per-module prices and changing modules changes the bill, so it stays with support. Say if owners should switch modules themselves.

## Receipt template (BO-Receipt, 2026-12-15)

- Settings › Receipt template sets paper width (58 / 80 mm), language, logo, exchange rate, riel total, VAT line, modifiers and a 2-line footer, with a live preview. The POS receipt follows it: paper width (and the print page size), words in the receipt language, both product names on "Khmer + English", the shop footer unless a branch has its own.
- "Khmer + English" and "Khmer" both use the Khmer receipt words (which already say "TOTAL សរុប"); "Khmer + English" also prints the second product name.
- The board's "Feedback QR at the bottom" is left out: there is no feedback page to link to. "Print test" prints the preview through the browser.
- The board's "sent as e-receipt" is left out: receipts are only printed.

## Subscription & billing (BO-Billing, 2026-12-15)

- Plan cards, next payment, invoices and cancelling, as on the board.
- ⚠️ **Upgrade / Downgrade sends a request to the platform team instead of switching at once.** A plan change changes the bill (no proration yet) and a smaller plan may be below what the shop uses, so a person does it (Admin › Clients › Change plan). The request is a new support ticket (`support_tickets`, also the start of the Admin-Support inbox). The plan shows "Change requested" until the ticket is solved. Say if owners should switch plans themselves.
- "Cancel subscription" sets cancel at period end (the shop keeps selling until then) and can be undone with "Keep subscription". The board's "keeps your data for 90 days" is not stated: there is no data deletion schedule yet.
- There is no online "Pay now" or "Change payment method": shops pay as in BILLING_PAYMENT_INSTRUCTIONS with the invoice number. That note is shown in Next payment while an invoice is open. "Billing details & VAT invoice" opens Settings › Tax & VAT.
- Local test data: plans Starter $15, Growth $29, Pro $49 (the board's placeholder prices) were created in the local database, and Mlob Test Cafe was put on Growth.

## QR menu ordering and codes (BO-QR-Settings, BO-QR-Codes, QR-Tent-Print, 2026-12-15)

- Settings › QR menu ordering: on or off per branch (a branch turned on with no codes gets a counter code), payment, accepting orders, hours & languages, look (logo from Business info, one accent colour) and a live preview of the menu. Stored in `tenants.qr_settings`; `branches.qr_ordering` is new (new migration, on by default).
- ⚠️ **"Pay now with KHQR" is shown but cannot be picked**: it needs live KHQR payments. QR orders stay "pay at the counter".
- Orders are refused while ordering is closed: branch switched off, outside its opening hours, or within the "stop taking orders" margin before closing (new error `QR_ORDERING_CLOSED`). Branches without hours count as always open.
- ⚠️ **New "Reject automatically if nobody answers"** (Never / 5 / 10 / 15 min, manual accept only). The board says the POS chimes every 60 s; nothing says when an unanswered order should end, so this option was added. Every minute, unpaid QR orders with nothing sent to the kitchen that are older than the limit are cancelled, and the customer sees that the shop could not take the order. Default: Never.
- Khmer is always on the menu; English and Chinese can be turned on or off. "N of M products have no Chinese name yet" links to Products.
- An accent that is too light for white button text is darkened until it passes AA contrast, and the page says which colour is used.
- QR codes now have a type, table or counter (`qr_codes.kind`, new), and remember their last scan (at most one write a minute; the back office preview doesn't count). Codes made by onboarding before this get their type from their label.
- The codes list follows the board: name, type, last scan, orders today (this business day), status. "Add table codes" makes "Table 1…N" in one go, skipping names the branch already has, and links a dining table of the same name. "Add counter code" adds a take-away code. Owners open the list from QR menu ordering; managers, who can't open those settings, find it in the menu.
- ⚠️ **Table tents print from the browser** (one A4 sheet per code, fold in half, top half upside down), with a choice of languages, logo and the "Pay by KHQR" line (off by default until KHQR is live). There is no "Download PDF" or "PNG codes (.zip)": "Save as PDF" in the print dialog gives the PDF, and each code still downloads as SVG. The tent's small print is in English, as on the board. The board's "Code T-05" is the code's number in the list (T- table, C- counter).

## Page states, phone lists and reports (BO-States, BO-Phone-Set, BO-Reports, 2026-12-15)

- Empty first day: Home shows "No sales yet today" with "Set up a register" (Branches & devices) and "See yesterday".
- No permission: a 403 page in the back office says who is signed in, with which role, and names the owner to ask. The board's wording is about Reports; the page uses one wording for every page ("This page isn't open to your role").
- No search results: the stock items list offers "Add “oat milk”" (the form opens with the name filled in) and "Clear search". Other lists keep Filament's plain "No results".
- Saved toast with undo: a changed exchange rate shows "$1 = ៛4,050 · Rate saved. 3 of 5 devices updated; 2 will update when online." with Undo. "Updated" means online in the last 10 minutes, because registers fetch the rate when they sync. Undo saves the previous rate again as a new rate, so the history keeps both changes.
- Loading skeletons and "error · retry" are Filament's own loading and error handling; no new pattern was added.
- Phone: every list now shows stacked rows on a phone. The first column is the title and the rest show as "label … value". Products hide category, sizes and modifier groups on a phone. The board's category chips above the phone product list are not added: the filters stay.
- Reports: a list on the left (Sales summary, By item, By category, By staff, By payment method, By order source, Shifts & cash, Refunds & voids, Tax (VAT)), dates in the header, and the branch from the sidebar. Every report is compared with the same number of days just before; the board's compare picker has no other options. The summary has net sales with the change, orders with the average, the best day, sales by order source, a net-sales-by-day chart and the day table with Gross (before discounts), Discounts, Refunds, Net, KHQR, Cash and a total row. "By category" uses each product's category today. Ranges are at most a year. New CSV exports: by category, by order source.

## Product import (BO-Import, 2026-12-15)

- Products › Import: upload a file, match its columns (guessed from the header row), review every row, then import. Ready = imported; Check (no Khmer name) = imported, English shows; Fix (no name, no or bad price, same name as an earlier row, already on the menu) = skipped. Categories are matched by English name, or made. Up to 1,000 rows and 2 MB. The import is written to the audit log.
- ~~⚠️ **CSV only, not .xlsx.**~~ (.xlsx added, see Follow-ups) Reading Excel files needs a new package (`openspout/openspout`, the usual one for this). Excel and Google Sheets both save CSV, and the page says how. Say if you want .xlsx and I'll add the package.
- Prices are read in dollars ("$1.75", "1.75" or "1,75"); riel prices, sizes, modifier groups and images are not imported and are set on each product afterwards.

## Platform admin (Admin-Clients, Admin-Client, Admin-Plans, Admin-Subscriptions, Admin-Usage, Admin-Support, Admin-Audit, 2026-12-15)

- `/admin` opens on Clients. Menu: Clients, Subscriptions & invoices, Plans & modules, Usage, Support tools, Audit log, Platform users.
- Clients: paying clients, monthly recurring revenue (plan price per month while it pays; yearly plans count a twelfth), trials, past due. Tabs: All, Needs attention, Trials, Past due, Not syncing. Health, most urgent first: Suspended, Past due N days, Not syncing (a paired device and no sync for 24 h), Setup not finished, Trial, Healthy. "Company ID" is the client's slug. Export gives a CSV of the list.
- Client page: plan, sales in the last 30 days with the KHQR share, devices with their last sync, invoices, modules (on/off, changed from Edit), the last 20 audit entries and the client's support tickets. Actions: start or change plan, cancel at period end, suspend or activate, edit, reset the owner's sign-in.
- ~~⚠️ **Reset owner sign-in sends an email reset link.**~~ (a copyable reset link for owners without email was added, see Follow-ups) An owner who signs in by phone with no email can't be reset here; it needs an SMS provider (same as the sign-up OTP).
- ~~⚠️ **Not built: "Force resync", "View as client" and "Extend trial / grace".**~~ (all three built, see Follow-ups) View as client means signing in as the shop owner, and extending a trial or grace period changes what the shop pays: both touch security or money, so tell me how they should work. Force resync needs a push channel to the devices, which isn't there yet.
- ~~⚠️ **No sync error log**~~ (built, see Follow-ups): devices only report when they last synced, so the client page and Support tools show the last sync, not errors.
- Plans & modules: plans with price, branch and device limits, what they include, how many clients use them, and whether they're offered. ~~⚠️ **Modules have no prices of their own**~~ (add-on prices built, see Follow-ups): the board shows module add-on prices, but modules come with the plan. Say if add-ons should be sold separately.
- Subscriptions & invoices: billed this month, collected, outstanding, cancelled this month; tabs All, Unpaid, Overdue, Paid. Mark paid and void as before.
- ~~Reminders are sent by hand~~ (automatic reminders added, see Follow-ups): "Remind" (one invoice) and "Send all reminders" (every overdue one) send a message on the shop's Telegram chats in the shop's language, with BILLING_PAYMENT_INSTRUCTIONS. There are no automatic day 1, 3 and 7 reminders yet. A shop with no Telegram chat can't be reminded from here.
- ⚠️ **The board says selling never stops without a manual suspend, but billing still suspends a shop automatically BILLING_GRACE_DAYS (7) days after an invoice is overdue**, as decided for billing. The page says so. Say if suspending should only be manual.
- Usage: sales processed in the last 30 days, devices active today, how fast KHQR payments are confirmed (under 10 s, expired, failed), sales per day, feature use as a share of clients, top 10 clients.
- Support tools: an inbox of tickets from the back office (open first), the ticket with the client's health and devices, status buttons (open, waiting, solved), private notes, and for a plan change request "Change plan to …", which changes the plan and solves the ticket. Every tool use is written to the audit log. ~~⚠️ **No reply from here**~~ (Telegram reply added, see Follow-ups; SMS still needs a provider).
- Audit log: every client's entries, newest first, read only.

## Customer QR menu (QR-Journey 1–3, QR-Edge 1–2, QR-Languages, QR-Branding, 2026-12-15)

- First scan opens on the shop (logo or first letter, name, Khmer name, branch, "Open until …", the table) and a language choice; the choice is remembered on the phone, so the next scan opens the menu. The back office preview opens on the menu.
- Menu: search (names in both languages and descriptions), category chips that follow the scroll, the other-language name under each dish, photo only when there is one, "Popular" and "Sold out". Popular = the branch's three best sellers of the last 30 days (paid orders, at least 3 sold), refreshed every 10 minutes.
- Item options: a product with sizes starts on its first size (no separate "Regular"); options marked as the default start chosen; a required single choice can only be changed, not cleared; the price updates live; "Add to order" waits for every required group. Lines can be edited from the cart.
- **Sold out now counts on the QR menu**: a dish marked sold out at the branch can't be added or ordered from the QR menu (the POS is unchanged). If one sells out while it's in the cart, it's removed and the cart says so, with two other dishes of the same category to try.
- Checkout: lines with options, edit and quantity, note for the shop, items, service charge, VAT when added on top, total in dollars and riel, how to pay, "Place order".
- Order status (refreshes every 10 s): "Order sent · pay at the counter" with the number (take-away) or "Order sent to the staff" (table), Received → Preparing → Ready (take-away) or Served (table) with times, the bill, "Order more". Ready for take-away shows the big pickup number; served shows "Served to Table N". The pickup number is the order's number for the day.
- Rejected: an order the shop voided (or auto-rejected) shows "The shop couldn't take this order" with the reason staff typed.
- Closed: outside opening hours, or with QR ordering switched off, the page says so with the next opening time and the week's hours; the menu can still be browsed but not ordered from.
- A code that is unknown, switched off or replaced shows "This QR code no longer works" (still a 404); a suspended shop or one without the QR menu shows "This menu isn't available right now".
- No internet: Livewire's offline state shows "No internet. Your cart is saved on this phone." (the cart lives in the page, so it survives the drop).
- Languages: Khmer and English, plus Chinese when the shop turns it on. Dishes without a Chinese name show the English one; the interface has its own Chinese text. ⚠️ **Chinese and Khmer copy need a native speaker's review.**
- Branding: the shop's logo and accent colour (darkened when needed for AA contrast); everything else uses the design tokens.
- ⚠️ **Not built: paying by KHQR on the phone (QR-Journey-2 · 5, KHQR expired)**, because KHQR isn't live; orders are paid at the counter or table, and the page says how. "Refunded by KHQR" is replaced by "Nothing was charged" / "Ask the staff about your refund".
- ~~⚠️ **Not built: "Call staff", "Request bill" and "Get e-receipt".**~~ (built, see Follow-ups) Call staff and request bill need a new alert on the POS (pos-web) and a way to stop abuse; e-receipts were left out earlier. Say if you want them.

## Follow-ups to the ⚠️ items (2026-12-15)

The owner accepted the decisions above and asked for the open items to be built.

### Billing
- **Automatic reminders**: every day at 09:00 (billing time zone) an unpaid invoice is reminded on the shop's Telegram chats 1, 3 and 7 days after its due date (`BILLING_REMINDER_DAYS`), at most once a day. Shops without a Telegram chat are skipped; Remind by hand still works.
- **Extend trial** (Admin › client, while the trial runs): 3, 7, 14 or 30 more days with a reason. The first invoice moves with the trial end.
- **Extend due date** (Admin › Subscriptions & invoices, unpaid invoices): 3, 7, 14 or 30 days with a reason, counted from today when the invoice is already overdue. The standing is worked out again at once, so a shop suspended for that invoice sells again. This is the board's "extend grace"; the automatic suspension after BILLING_GRACE_DAYS stays as decided.
- Both are written to the audit log with the admin, the days, the old and new date and the reason.

### Support tools
- **View as client** (Admin › client): the platform admin sees the back office signed in as the shop's owner, for 30 minutes, with a banner ("Viewing … · view only · ends HH:MM") and a Stop viewing button. Start and stop go to the shop's audit log, which the owner can read. It is **view only** by two locks: requests that could change something are refused (any form post, and back-office actions other than paging, sorting, filtering and loading a field's data), and the database connection is read only for the request, so anything missed still cannot write. Opening a form (e.g. Add staff) is refused too: support sees lists and settings, not edit forms. Sign out or the end of the 30 minutes goes back to the admin's own account.
- The view-only lock runs on the real request (the web group, which Livewire's update endpoint uses, and the office pages), not as Livewire "persistent" middleware: Livewire replays that middleware on a GET of the page before the action, which would lift the read-only mode too early. The same replay ended /admin's "every shop" bypass before admin actions ran; that bypass now lasts the whole Livewire request.
- **Force resync** (Admin › client: one device, or Force resync for all): a `device.resync` event on the branch channel. The POS pushes what it has waiting, then downloads menu, tables and settings again, and says so. A device that is offline resyncs when it reconnects (its normal catch-up), as the event isn't kept.
- **Sync error log**: every change a device sends that the server refuses (code and message) is kept 30 days, pruned daily. The client page shows the last error per device and the latest 15; Support tools show the last error per device.
- **Copy reset link** (Admin › client, for an owner without email): a signed link, valid an hour and once (it carries a fingerprint of the current password), that support hands over by phone or Telegram. The owner chooses a new password there. Making the link and using it are audited.
- **Reply** (Support tools): the answer goes to the shop's Telegram chats (the ones set up for the daily summary, where the platform bot already is), is kept on the ticket, and the ticket waits for the client. Without a Telegram chat the button is off: call the owner.

### Module add-ons
- The platform admin sets a monthly price per module (Plans & modules › Set price) and whether it's offered. Core is never sold separately.
- The owner (only: it's billing) adds or removes add-ons on Subscription & billing; Settings › Modules shows the price and links there. A plan that includes the module never bills it as an add-on, and changing to such a plan drops it from the add-ons.
- **On**: works at once, billed from the next invoice, nothing for the rest of the current period (no proration). **Off**: stops at once and isn't on the next invoice; what was paid for the current period is not refunded (the confirmation says so). Data is kept.
- Price on the invoice = the price on the day the invoice is issued; a yearly plan bills an add-on 12×. Not offered any more = no new shops; shops that have it keep paying its price. Invoices now carry lines (plan, then each add-on); older invoices have none and show the plan name.
- MRR counts add-ons. Add-on switches are in the shop's audit log; price changes go to the application log (there's no platform-level audit log yet).

### QR menu: calls and e-receipt
- **Call staff / Request bill** (table QR codes, while the shop takes QR orders; Request bill hides once the order is paid): a `table.called` event to the branch. Registers and waiter phones chime and show "T5 is calling staff" / "T5 asks for the bill" with a button to the tables; kitchen screens don't. Not stored: a device offline at that moment misses it.
- Against abuse: one call of each kind per table every 2 minutes (the customer sees "Staff were called a moment ago"), and at most 10 calls an hour from one network address. Counter codes can't call.
- **E-receipt**: once an order is paid, the order screen shows "Get e-receipt", a signed link (`/r/{order}`) to a public receipt page in the customer's language: shop, branch, VAT TIN when registered, items with options, discount, service, VAT, total in $ and ៛, payments and change, refunds, the rate and the branch's receipt footer. It says it isn't a tax invoice (those stay with the shop). The link doesn't expire; it can't be guessed because it's signed.

### Products import: Excel
- Products › Import also takes `.xlsx` (the first sheet; other sheets are ignored), with the same 1,000-row and 2 MB limits and the same column matching and review. Whole numbers read as typed (a barcode stays 8850000000001, not 8.85E+12), decimals without trailing zeros, dates as YYYY-MM-DD. Old `.xls` files aren't read: save them as .xlsx or CSV.
- Package: `openspout/openspout` (^4.28), the usual PHP library for reading Excel files; it streams the sheet row by row and needs no extra PHP extensions. Filament already installs it for its own exports, so nothing new is downloaded; it's now required directly so the import doesn't depend on Filament's internals.

### ABA PayWay KHQR
Built from developer.payway.com.kh (QR API, Check transaction, Close transaction), with every request format checked against the sandbox.
- **Whose money:** each shop connects its **own** ABA PayWay merchant account in Settings › Payments (merchant ID + API key). Customers pay straight into it; the platform never holds shop money. The details are stored encrypted with APP_KEY (`tenants.payway_credentials`, hidden from serialisation) and are only saved after PayWay accepts them: a $0.01 test QR that is closed at once.
- **The platform's `.env` account** is the sandbox account for testing. It is used for shops without their own account only when `PAYWAY_USE_PLATFORM_ACCOUNT=true`, and never in production.
- **QR:** `POST generate-qr` with `payment_option=abapay_khqr`, `currency` USD ("3.50") or KHR (whole riel), `lifetime` = the QR expiry (3 minutes minimum), `qr_image_template` from `PAYWAY_QR_TEMPLATE` (default `template3_color`). The QR string (real KHQR) is shown by the POS; `tran_id` is the payment UUID without dashes, first 20 characters.
- **Paid only when PayWay says so:** `check-transaction-2` returning APPROVED (or PAID/COMPLETED) for the right amount confirms; DECLINED/CANCELLED fails; anything else stays pending. Polling (`CheckKhqrPayment`) and the callback both use this check.
- **Callback:** PayWay posts to `/webhooks/payments/payway` (sent only when APP_URL is https). The body is **never trusted**: only its `tran_id` is read, then Check transaction gives the answer. PayWay doesn't document a signature for QR callbacks, so a forged callback can only trigger a status check. Bad `tran_id` → 401; unknown → 200, logged.
- **Not offered** (PAYMENT_METHOD_NOT_SUPPORTED) to a shop that hasn't connected PayWay when `PAYMENTS_KHQR_GATEWAY=payway`.
- **Currencies:** which currencies an account takes is set by ABA. The sandbox account refuses KHR ("Payment currency is not allowed"); such a refusal fails the payment with PAYMENT_GATEWAY_ERROR and the cashier can pick USD or another method.
- **Going live:**
  1. Set `PAYWAY_BASE_URL=https://checkout.payway.com.kh`.
  2. Ask ABA to whitelist the server's domain/IP.
  3. Set an https `APP_URL` so callbacks arrive.
- ⚠️ **Not built:**
  - refunds through PayWay (needs ABA's RSA public key for `merchant_auth`); refunds stay manual in the PayWay portal
  - over-payments flagged `payment.received_needs_review` are still refunded by a person

### One-time codes: Telegram Gateway
- **Chosen first: Telegram Gateway** (core.telegram.org/gateway), Telegram's own service for verification codes:
  - Telegram delivers the code from its official "Verification Codes" chat to the Telegram account of that phone number. No bot or chat has to exist first.
  - Price: $0.01 per delivered code (Telegram says up to 50× cheaper than SMS).
  - Free to the account's own number, so you can test it at no cost. A code that isn't delivered within its lifetime is refunded, and refused requests (e.g. no Telegram on that number) are not charged.
  - Telegram is widely used in Cambodia, so most owners can receive it.
- **How it works:** `OTP_DRIVER` now lists senders, and the first one that supports a channel sends it.
  - `telegram` uses `TELEGRAM_GATEWAY_TOKEN` and only takes the Telegram channel. Sign-up and sign-in show the Telegram option only when it is set.
  - `log` is for development.
  - Production: `OTP_DRIVER=telegram`. Local: `telegram,log` (Telegram for real, SMS to the log).
  - The code is still ours: generated, HMAC-stored and checked by `OneTimeCodes`. Telegram only delivers it (`sendVerificationMessage` with `code`, `ttl` = OTP_TTL_MINUTES, `payload` = purpose).
- **Not used yet:** delivery reports (`callback_url`, signed `X-Request-Signature`) and `checkVerificationStatus`. Neither is needed, because we check the code ourselves.
- **SMS: PlasGate** (`OTP_DRIVER=…,plasgate`). It is the Cambodian gateway licensed with Smart, Cellcard, Metfone, qb and CooTel, and new accounts get $3 of free test credit.
  - Request format from PlasGate's REST API docs (cloud.plasgate.com › Support › REST, also matching its own client library): `POST https://cloudapi.plasgate.com/rest/send?private_key=…`, header `X-Secret`, JSON `{sender, to, content}`, 200 requests a minute. `to` is digits without "+", e.g. 85512345678.
  - The code is wrapped in PlasGate's `#ma#…#ma#` mask: the phone shows it, PlasGate's transaction report shows `******`, so nobody with portal access can read live codes.
  - Not used: the HTTP API (it takes the account password), SMPP (a stateful connection we don't need), and "IP Verification". That last one is PlasGate's network-based phone check, which needs mobile data; it could replace SMS codes later but is a separate paid subscription.
  - Checked live: a refusal answers 400 `{"message":{"to":"Invalid phone number"}}`; a real send (2026-12-15, to the owner's own phone, sender PlasGateUAT) answered 200 `{"queue_id": "…", "message_count": 1}`.
  - The text follows the app language. The Khmer text fits in one SMS: 69 of the 70 characters a Unicode SMS allows.
  - Keys go in `PLASGATE_PRIVATE_KEY` / `PLASGATE_SECRET` (single-quoted: it contains `$`). SMS is offered only once `PLASGATE_SENDER` is set to the sender ID PlasGate registered.
  - Sender ID: PlasGate gave the testing sender `PlasGateUAT` (11 characters, the maximum), set in the local `.env`; the keys are confirmed by that first send. ⚠️ For launch, ask PlasGate to register a branded sender ID (e.g. the product name) and set it in `PLASGATE_SENDER` in production.

### E-invoicing: CamInvoice research
- **What it is:** CamInvoice is run by GDDE (MEF) and was launched by Prakas 075 (22 Jan 2025). It is a clearance system: invoices are submitted as structured documents, validated, and returned with a verification QR.
- **Who must use it:** today it is mandatory only for **B2G**, i.e. suppliers invoicing the listed ministries (28 institutions by 2026, per MEF circulars 003/012/017/007). B2B is voluntary and has no published date. B2C, i.e. café and shop receipts, is not covered. So a small shop's POS receipts don't need CamInvoice today.
- **API docs:** the official developer site (e-invoice.gov.kh / developer.e-invoice.gov.kh) refuses automated access. Vendor pages describe OAuth client credentials, UBL 2.1 XML and submit/status/download endpoints, but none of that is from an official source. So **no driver is written**: `EINVOICE_DRIVER=none` stays, and the tax-document pipeline (`EInvoiceSubmitter`, immutable documents, `SubmitTaxDocument`) is ready for one.
- **Best path (recommended):**
  1. Register the platform as a CamInvoice **system-provider member**, so one integration serves every shop (not each shop on its own). The steps vendors describe: Ministry of Commerce + GDT registration, a CamDigiKey account, apply on the e-Invoice Portal, NDA, integration tests on their test environment, then an MOU.
  2. Then build the driver from the docs and test credentials GDDE gives.
  3. Shops that sell to government would then opt in under Settings › Tax.
- Don't pay a third-party connector (e.g. Odoo modules): none is accredited, and they target Odoo rather than this system.

