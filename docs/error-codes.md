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

Domain-specific codes (e.g. `ORDER_ALREADY_PAID`, `PAYMENT_EXPIRED`) are added to the enum and
this table with the features that raise them.
