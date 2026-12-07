#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ "${CODESPACES:-}" != true || "${MUZIK_ADM08_CONTAINER:-}" != 1 || -z "${CODESPACE_NAME:-}" || -z "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}" ]]; then
    echo 'Run only inside the dedicated ADM-08 Codespace.' >&2
    exit 1
fi
if [[ ! "${CODESPACE_NAME}" =~ ^[a-zA-Z0-9-]+$ || "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}" != app.github.dev ]]; then
    echo 'Unexpected preview domain.' >&2
    exit 1
fi
if [[ -e .env || -e bootstrap/cache/config.php ]]; then
    echo 'Existing environment/config cache detected; refusing to overwrite. Use a fresh review checkout.' >&2
    exit 1
fi
if [[ "$(PGHOST=db PGUSER=muzik_adm08 PGDATABASE=muzik_adm08 psql -XAtqc "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public'")" != 0 ]]; then
    echo 'Review database is not empty; refusing to bootstrap.' >&2
    exit 1
fi
# No inherited production configuration or credentials.
unset DB_URL DATABASE_URL APP_KEY
export APP_ENV=local APP_DEBUG=false DB_CONNECTION=pgsql DB_HOST=db DB_PORT=5432 DB_DATABASE=muzik_adm08 DB_USERNAME=muzik_adm08 DB_PASSWORD=
export APP_URL="https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}"
export SESSION_SECURE_COOKIE=true MAIL_MAILER=log
umask 077
cat > .env <<EOF
APP_NAME="Muzik OS SYNTHETIC REVIEW"
APP_ENV=local
APP_DEBUG=false
APP_URL=$APP_URL
ASSET_URL=$APP_URL
APP_KEY=
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=muzik_adm08
DB_USERNAME=muzik_adm08
DB_PASSWORD=
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=log
EOF
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --prefer-dist --no-progress
npm ci
php artisan key:generate
php artisan migrate
npm run build
MUZIK_ADM08_CREDENTIAL_FILE=/tmp/muzik-adm08-credentials php artisan db:seed --class=Adm08ReviewSeeder
echo 'Synthetic login credentials are in /tmp/muzik-adm08-credentials (private to the container). Do not copy to GitHub or chat.'
echo 'Bootstrap finished. Verify port 8000 is Private before starting the server.'
echo 'Run: php artisan serve --host=0.0.0.0 --port=8000 --no-reload'
