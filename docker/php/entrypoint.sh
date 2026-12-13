#!/usr/bin/env bash
# Prepares the project the first time the "app" container starts:
# .env, Composer packages, app key, database migrations and seed data.
# The queue and scheduler containers skip this (they wait for "app" to be healthy).
set -euo pipefail

cd /var/www/html

if [ ! -f artisan ]; then
    cat >&2 <<'MSG'
[visilumo] The project folder is not visible inside the container (/var/www/html has no "artisan").
[visilumo] Start the stack with Docker Compose from the folder that contains compose.yaml:
[visilumo]     cd path/to/visilumo && docker compose up -d --build
[visilumo] Do not start the "visilumo-php" image on its own (for example with "docker run" or the
[visilumo] Run button in Docker Desktop): it needs the project folder mounted by compose.yaml.
[visilumo] Docker Desktop: also check Settings > Resources > File sharing includes the project folder.
MSG
    exit 1
fi

if [ "${VISILUMO_BOOTSTRAP:-0}" = "1" ]; then
    if [ ! -f .env ]; then
        echo "[visilumo] Creating .env for Docker from .env.example"
        cp .env.example .env
        sed -i \
            -e 's|^DB_HOST=.*|DB_HOST=mysql|' \
            -e 's|^DB_PASSWORD=.*|DB_PASSWORD=secret|' \
            -e 's|^MAIL_MAILER=.*|MAIL_MAILER=smtp|' \
            -e 's|^MAIL_HOST=.*|MAIL_HOST=mailpit|' \
            -e 's|^MAIL_PORT=.*|MAIL_PORT=1025|' \
            .env
    fi

    if [ ! -f vendor/autoload.php ]; then
        echo "[visilumo] Installing Composer packages (first run, takes a few minutes)"
        composer install --no-interaction --prefer-dist
    fi

    if ! grep -qE '^APP_KEY=.+' .env; then
        echo "[visilumo] Generating APP_KEY"
        php artisan key:generate --force
    fi

    echo "[visilumo] Waiting for MySQL"
    for _ in $(seq 1 60); do
        if php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); } catch (Throwable $e) { exit(1); }'; then
            break
        fi
        sleep 2
    done

    echo "[visilumo] Running migrations and seeders"
    php artisan migrate --seed --force
    php artisan storage:link >/dev/null 2>&1 || true
fi

exec "$@"
