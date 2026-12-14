# API error codes

Every error response has this shape:

```json
{ "message": "…", "code": "VALIDATION_FAILED", "errors": { "qty": ["The qty field must be at least 1."] } }
```

Clients should switch on `code`, never on `message` (it is translated). Codes are defined in
`app/Enums/ErrorCode.php`; their messages in `lang/{en,km}/errors.php`. Never rename a code that
has shipped in v1.

| Code | HTTP | When |
| --- | --- | --- |
| `VALIDATION_FAILED` | 422 | Request data failed validation; `errors` holds field messages |
| `UNAUTHENTICATED` | 401 | Missing, invalid or revoked token |
| `FORBIDDEN` | 403 | Authenticated but not allowed (policy / gate) |
| `NOT_FOUND` | 404 | Unknown route, or a record that does not exist *for this tenant* |
| `METHOD_NOT_ALLOWED` | 405 | Wrong HTTP method for the route |
| `CONFLICT` | 409 | Request conflicts with the current state |
| `PAYLOAD_TOO_LARGE` | 413 | Body too large |
| `TOO_MANY_REQUESTS` | 429 | Rate limited; see the `Retry-After` header |
| `SERVICE_UNAVAILABLE` | 503 | Maintenance or a dependency is down |
| `HTTP_ERROR` | 4xx | Any other client error |
| `SERVER_ERROR` | 500 | Unexpected error (details hidden) |
| `TENANT_CONTEXT_MISSING` | 500 | Server bug: tenant data accessed without a tenant |
| `INVALID_PAIRING_CODE` | 422 | Pairing code unknown, used or expired |
| `INVALID_LOGIN` | 401 | Owner sign-in for device setup: wrong phone/email or password (`errors.attempts_left`) |
| `LOGIN_LOCKED` | 423 | Too many wrong owner passwords; see the `Retry-After` header |
| `SETUP_TOKEN_INVALID` | 401 | The device-setup sign-in expired or was already used |
| `DEVICE_REVOKED` | 401 | The device was revoked in the back office |
| `NOT_A_DEVICE` | 403 | A device-only endpoint called with a non-device token |
| `TENANT_SUSPENDED` | 403 | The shop is suspended |
| `INVALID_PIN` | 422 | Wrong PIN or unknown/inactive staff (same answer for both) |
| `STAFF_LOCKED` | 423 | Too many wrong PINs; locked for a few minutes |
| `STAFF_NOT_ALLOWED_HERE` | 422 | Staff member is assigned to another branch |
| `STAFF_SESSION_REQUIRED` | 401 | Missing/expired `X-Staff-Token` |
| `EXCHANGE_RATE_NOT_SET` | 409 | The shop has no USD→KHR rate yet |
| `ID_CONFLICT` | 409 | A client-generated UUID already belongs to another record (or another shop) |
| `ORDER_NOT_EDITABLE` | 409 | The order has payments or is closed |
| `ORDER_VERSION_CONFLICT` | 409 | `version` sent does not match the server's (another device changed it) |
| `ORDER_ALREADY_PAID` | 409 | Payment on an order with nothing left to pay |
| `ORDER_CLOSED` | 409 | Payment on a voided or refunded order |
| `ORDER_HAS_PAYMENTS` | 409 | Void of an order with confirmed payments |
| `ORDER_HAS_DISCOUNT` | 409 | Moving items (merge / split) from or to an order with a discount |
| `ORDER_NOT_PAID` | 409 | Refund of an unpaid order |
| `PRODUCT_UNAVAILABLE` | 422 | Inactive/deleted product or variant, or not sold at this branch |
| `INVALID_MODIFIERS` | 422 | Modifier not offered for the product, or group min/max not met |
| `PRICE_MISMATCH` | 422 | Client price differs from the catalog and is not an approved override |
| `MANAGER_APPROVAL_REQUIRED` | 403 | Void, refund, price override or large discount without `approval` |
| `MANAGER_APPROVAL_INVALID` | 422 | `approval` staff is not a manager here, or wrong PIN (counts towards lockout) |
| `SHIFT_NOT_OPEN` | 409 | Cash payment/refund/movement with no open shift on the device |
| `SHIFT_ALREADY_OPEN` | 409 | Opening a second shift on a device |
| `SHIFT_CLOSED` | 409 | Cash movement on a closed shift |
| `VARIANCE_NOTE_REQUIRED` | 422 | Closing a shift with a cash difference over the threshold and no note |
| `INSUFFICIENT_TENDER` | 422 | Cash payment with nothing tendered |
| `AMOUNT_EXCEEDS_DUE` | 422 | Card/other payment larger than the amount due |
| `REFUND_EXCEEDS_PAID` | 422 | Refund larger than paid minus already refunded |
| `PAYMENT_METHOD_NOT_SUPPORTED` | 422 | Method not supported by this endpoint (e.g. KHQR before a gateway is set up) |
| `PAYMENT_GATEWAY_ERROR` | 502 | The gateway failed to create a KHQR charge (the payment is marked failed) |
| `WEBHOOK_SIGNATURE_INVALID` | 401 | A payment webhook whose signature does not verify |
| `MODULE_NOT_ENABLED` | 403 | A module-only feature (tables, QR menu, stock…) used by a shop without that module |
| `TABLE_NOT_FOUND` | 422 | `table_id` unknown, inactive or of another branch |
| `ITEM_ALREADY_SENT` | 422 | A line already sent to the kitchen was changed (only removing it or lowering its qty, with a manager, is allowed) |
| `KITCHEN_ITEM_UNAVAILABLE` | 422 | `item_ids` unknown, of another branch, not sent, or cancelled |
| `QR_MENU_UNAVAILABLE` | 404 | QR code unknown or turned off, shop suspended, or the shop has no QR menu module |
| `PLAN_LIMIT_REACHED` | 403 | Pairing a device (or adding a branch) beyond the plan's limit |
| `TAX_IDENTITY_MISSING` | 422 | A tax invoice was asked for, but the shop has no VAT TIN / registered name |
| `TAX_DOCUMENT_EXISTS` | 409 | The order already has a receipt and a tax invoice was asked for, or the reverse |

Domain-specific codes (e.g. `ORDER_ALREADY_PAID`, `PAYMENT_EXPIRED`) are added to the enum and
this table with the features that raise them.
