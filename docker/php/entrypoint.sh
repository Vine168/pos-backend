#!/usr/bin/env bash
# Container entrypoint.
#   CONTAINER_ROLE=app  -> prepares the project (deps, .env, key, migrations), then runs the command.
#   any other role      -> waits until the app container has finished preparing, then runs the command.
set -euo pipefail

cd /var/www/html
READY_FILE=storage/framework/.docker-ready
ROLE="${CONTAINER_ROLE:-app}"

wait_for_db() {
    local tries=0
    until pg_isready -h "${DB_HOST:-postgres}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME:-pos}" >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            echo "[entrypoint] database not reachable after 60s" >&2
            exit 1
        fi
        sleep 1
    done
}

if [ "$ROLE" = "app" ]; then
    rm -f "$READY_FILE"

    if [ ! -f vendor/autoload.php ]; then
        echo "[entrypoint] installing composer dependencies"
        composer install --no-interaction --prefer-dist
    fi

    if [ ! -f .env ]; then
        echo "[entrypoint] creating .env from .env.example"
        cp .env.example .env
    fi

    if ! grep -qE '^APP_KEY=.+' .env; then
        php artisan key:generate --force
    fi

    wait_for_db
    php artisan migrate --force
    [ -e public/storage ] || php artisan storage:link
    [ -d public/js/filament ] || php artisan filament:assets

    mkdir -p storage/framework && touch "$READY_FILE"
    echo "[entrypoint] app ready"
else
    echo "[entrypoint] ($ROLE) waiting for app container"
    until [ -f "$READY_FILE" ] && [ -f vendor/autoload.php ]; do sleep 1; done
fi

exec "$@"
