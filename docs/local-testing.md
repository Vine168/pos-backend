# Testing everything locally

A checklist to try every feature on your own machine before hosting. Tick each box as you go. Anything that goes wrong: note the screen, what you did and what you saw, and send it to me.

## 1. Start

| What | How |
|---|---|
| Backend (API, back office, admin, QR menu) | `cd pos-backend && docker compose up -d` → http://localhost:8001 |
| POS app | `cd pos-web && npm run dev -- --host` → http://localhost:5173 |
| From a phone or tablet (same Wi-Fi) | Use the Mac's name instead of localhost, e.g. http://Chim-Vine.local:5173 and http://Chim-Vine.local:8001/m/{code}. It keeps working when the Wi-Fi IP changes. If a phone can't open `.local` names, use the IP from System Settings › Wi-Fi › Details. |
| Emails (password resets, invoices) | Mailpit: http://localhost:8025 |
| Queue dashboard | http://localhost:8001/horizon |

Already running: queue workers (Horizon), the scheduler (daily summaries, billing, reminders) and real-time updates (Reverb, port 8080).

## 2. Test accounts

| Where | Login |
|---|---|
| Platform admin (`/admin`) | admin@pos.test / password |
| Demo shop "Kafe Mekong", back office (`/office`) | owner@kafemekong.test / password |
| Kafe Mekong staff PINs (POS app) | Sokha (manager) 1111 · Dara (cashier) 1234 · Bopha (waiter) 2222 · Vuthy (cashier, 2nd branch) 3333 |
| QR menu codes | Back office › Settings › QR codes (each code opens `/m/{code}`). A fresh `migrate:fresh --seed` also adds Kafe Mekong's counter code `/m/kafemekongdemo`. |
| Your shop "Mlob Test Cafe" | your phone +855 99 888 777 and your password |

To test sign-up from scratch, use a new phone number at http://localhost:8001/office/register.

## 3. What is real and what is a test locally

| Feature | Locally |
|---|---|
| SMS codes | **Real**: PlasGate sends a real SMS from "PlasGateUAT" and uses your test credit. Codes for numbers that can't get SMS go to the log (`storage/logs/laravel.log`). |
| Telegram summaries / alerts | **Real**: sent to "Chim & POS" (Mlob Test Cafe, Toul Kork branch) |
| KHQR | **ABA PayWay sandbox**: the QR is a real KHQR from PayWay's test system. ⚠️ Don't pay it with your real bank app. To see the full "paid" flow, use the fake gateway (below). |
| Telegram sign-in codes | Off until you add a Telegram Gateway token |
| CamInvoice | Off (not needed for shop receipts today) |

**To test KHQR payments end to end**, switch to the fake gateway for a while:

1. In `pos-backend/.env` set `PAYMENTS_KHQR_GATEWAY=fake`, then run `docker compose exec app php artisan config:clear`.
2. Take a KHQR payment in the POS. The QR appears.
3. Mark the newest waiting KHQR paid: `docker compose exec app php artisan pos:fake-pay` (add `--fail` to test a refused payment, or give a payment id instead).
4. The POS should turn "Paid" on its own within a few seconds.
5. Switch back with `PAYMENTS_KHQR_GATEWAY=payway` and `config:clear`.

## 4. Checklist

### Sign-up and setup (back office)
- [ ] Sign up with a new number: the SMS code arrives, wrong codes are refused, "Resend" waits 60 s
- [ ] Setup wizard: business type, branch, menu, KHQR, staff, devices, all steps can be done or skipped
- [ ] Sign out, sign in again; "Forgot password" by SMS
- [ ] Back office in Khmer and in English (language switch)

### Menu and stock (back office › Products)
- [ ] Add a category, an item with sizes and modifiers, a photo
- [ ] Mark an item sold out, then available again
- [ ] Import products from CSV and from Excel (.xlsx), check the review screen
- [ ] Ingredients and stock: receive stock, see low-stock warnings

### Staff, branches, devices
- [ ] Add staff with a PIN and a role; a waiter can't do cashier things
- [ ] Add a second branch
- [ ] Pair a device: Back office › Devices › Pair, then type the code in the POS app

### Selling (POS app)
- [ ] Unlock with a PIN, open a shift with starting cash
- [ ] Sell: add items, sizes, modifiers, a note, a discount (and a discount above the cashier's limit, which asks for a manager)
- [ ] Pay cash in USD, in riel, and mixed; check the change (e.g. `$3.50 · ៛14,000`)
- [ ] Pay by card, and by KHQR (see section 3)
- [ ] Receipt prints / preview; reprint from Orders
- [ ] Refund an order, void an order
- [ ] Split a bill
- [ ] **Offline:** turn Wi-Fi off, sell two orders, turn it back on; both sync, nothing is lost (More › Sync log)
- [ ] Close the shift: count cash, see the difference; a difference over $1 goes to Telegram

### Tables, waiter and kitchen
- [ ] Tables screen: open a table, add items, move or merge tables
- [ ] Waiter screen on a second device or browser tab
- [ ] Kitchen screen (KDS): tickets arrive, mark them ready
- [ ] Customer display (CFD) shows the order and the total

### QR menu (on your phone, same Wi-Fi: use your computer's IP instead of localhost)
- [ ] Open a table code from Settings › QR codes on your phone, change the language (ខ្មែរ / English / 中文)
- [ ] Order, see the order status move as the shop accepts and prepares it
- [ ] Shop side: the order appears in the POS QR queue; accept and reject
- [ ] Table code: "Call staff" and "Request bill" ring on the POS
- [ ] After paying: "Get e-receipt" opens the receipt
- [ ] Shop closed / QR menu turned off: the customer sees the closed screen

### Settings (back office › Settings)
- [ ] Business info, VAT and service charge (check the totals change)
- [ ] Exchange rate: change it, undo it
- [ ] Receipt template: paper width, logo, footer, print test
- [ ] Payments: connect ABA PayWay with the sandbox merchant ID and API key from `.env`; "Connected" shows; disconnect
- [ ] Telegram: the daily summary chat, "Send test"
- [ ] QR menu settings and printing table tents

### Reports and dashboard
- [ ] Dashboard numbers match the sales you made today
- [ ] Sales report by day, item, staff and payment method; export

### Subscription (back office) and platform admin (`/admin`)
- [ ] Admin: clients list, open a client, "View as client" (read-only: saving is blocked), force resync
- [ ] Admin: plans and module prices; change a client's plan; extend a trial or due date
- [ ] Shop: Subscription page, add a module, see the invoice
- [ ] Admin: support tickets, reply (goes to Telegram)
- [ ] Billing run for a day: `docker compose exec app php artisan pos:run-billing --date=2026-12-31`, then check invoices and reminders

## 5. Handy commands

```sh
# Follow the server log (SMS/Telegram/PayWay errors show here)
docker compose exec app tail -f storage/logs/laravel.log

# Send the Telegram daily summaries due now
docker compose exec app php artisan pos:send-daily-summaries

# Start over with fresh demo data. ⚠️ This erases ALL local data, including Mlob Test Cafe
docker compose exec app php artisan migrate:fresh --seed
```
