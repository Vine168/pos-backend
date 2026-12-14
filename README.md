# pos-backend

Laravel backend for a multi-tenant SaaS point-of-sale platform for small businesses in Cambodia
(cafés, bubble tea shops, restaurants, mini-marts). It serves:

- the REST API (`/api/v1`) used by the POS web app (`pos-web`, separate repo)
- the owner back office (`/office`) and platform admin (`/admin`) — Filament, from Phase 1
- the public QR menu (`/m/{code}`, Livewire) and printable tax documents
- background jobs (Horizon), realtime events (Reverb) and scheduled reports and billing

Phases 0–5 are built: catalog and devices, orders / payments / shifts / offline sync, KHQR
(development gateway), reports and Telegram summaries, restaurant tables, kitchen tickets, QR
menu, retail stock, SaaS billing and e-invoicing readiness. Open questions are marked ⚠️ in
[docs/decisions.md](docs/decisions.md).

Project rules and the phase plan: [CLAUDE.md](CLAUDE.md). More docs in [docs/](docs).

## Quick start (Docker, ~5 minutes)

Requirements: Docker Desktop (or Docker Engine + Compose v2), `git`, `make` (optional).

```sh
git clone https://github.com/Vine168/pos-backend.git && cd pos-backend
cp .env.example .env        # optional — the app container creates it if missing
docker compose up -d --build   # or: make up
```

The first start installs Composer dependencies, generates `APP_KEY` and runs migrations.
Follow it with `docker compose logs -f app` and wait for `app ready`.

| What | URL |
| --- | --- |
| App / API | http://localhost:8000 (health: `/up`, `/api/v1/health`) |
| API docs (Scramble) | http://localhost:8000/docs/api |
| Horizon (queues) | http://localhost:8000/horizon |
| Reverb (websockets) | ws://localhost:8080 |
| Mailpit (mail catcher) | http://localhost:8025 |
| PostgreSQL | `localhost:5432` — db `pos`, user `pos`, password `secret` |
| Redis | `localhost:6379` |

Port already taken? Change `APP_PORT`, `FORWARD_DB_PORT`, `FORWARD_REDIS_PORT` or
`REVERB_FORWARD_PORT` in `.env` and run `docker compose up -d` again (keep `APP_URL` in sync with `APP_PORT`).
On Linux, set `DOCKER_UID` / `DOCKER_GID` in `.env` to the output of `id -u` / `id -g` before the first build.

### Demo data

`make fresh` (or `docker compose exec app php artisan db:seed`) creates, outside production:

| Who | Where | Sign in |
| --- | --- | --- |
| Super admin | http://localhost:8000/admin | `admin@pos.test` / `password` |
| Owner of *Kafe Mekong* | http://localhost:8000/office | `owner@kafemekong.test` / `password` |
| Staff PINs (POS) | Riverside branch | Sokha (manager) `1111`, Dara (cashier) `1234`, Bopha (waiter) `2222`; Vuthy `3333` works at Toul Tom Poung |

Pair a POS from **Office → Devices → Pairing code**. API flows: [docs/pos-api.md](docs/pos-api.md).
KHQR uses the development `fake` gateway: settle a payment with `php artisan pos:fake-pay {payment-id}`.
QR menu of the demo café: http://localhost:8000/m/kafemekongdemo (orders show on the POS as `source: qr`).
Telegram daily summaries need `TELEGRAM_BOT_TOKEN` in `.env` and a chat in **Office → Telegram summaries**.

### Services

| Service | Role |
| --- | --- |
| `app` | PHP 8.5 FPM — prepares the project, serves PHP to nginx |
| `nginx` | HTTP on `APP_PORT` |
| `postgres` | PostgreSQL 18 (`pos` for dev, `pos_testing` for tests) |
| `redis` | cache, sessions, queues |
| `horizon` | queue workers |
| `reverb` | websocket server |
| `scheduler` | `php artisan schedule:work` |
| `mailpit` | catches outgoing mail |

## Everyday commands

```sh
make test       # Pest suite            (docker compose exec app php artisan test)
make lint       # fix style with Pint   (./vendor/bin/pint)
make analyse    # Larastan level 6      (./vendor/bin/phpstan analyse)
make check      # everything CI runs
make shell      # bash inside the app container
make fresh      # migrate:fresh --seed
```

Running PHP on the host instead works too (PHP 8.3+ with `pdo_pgsql`): the default `.env` points at
`127.0.0.1`, so `php artisan test` uses the dockerised Postgres. Tests always use the separate
`pos_testing` database (forced in `phpunit.xml`), never your dev data.

## Quality gates

Every step must pass `./vendor/bin/pint`, `./vendor/bin/phpstan analyse` and `php artisan test`.
GitHub Actions ([.github/workflows/ci.yml](.github/workflows/ci.yml)) runs the same three checks on
pull requests and on pushes to `main` and `dev`.

## Layout

```
app/Actions            one class per use case (CreateOrder, ConfirmPayment, …)
app/Data               readonly DTOs passed between layers
app/Enums              statuses, types, ErrorCode, RoundingMode
app/Exceptions         ApiException + JSON renderer, tenancy exceptions
app/Http/Controllers/Api/V1   thin controllers (FormRequest → Action → Resource)
app/Models/Concerns    BelongsToTenant
app/Services/Money     all money math (integer cents / riel only)
app/Services/Pos       POS context, manager approval, shift cash
app/Filament           back office (/office) and platform admin (/admin) panels
app/Services/Tenancy   TenantContext
routes/api/v1.php      API v1 routes
lang/{en,km}           translations
docker/                Dockerfile, nginx, postgres init
docs/                  architecture, POS API flows, error codes, decisions
```
