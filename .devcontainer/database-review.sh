#!/usr/bin/env bash
# Explicit operator-only backup/recovery; never called by lifecycle hooks.
set -euo pipefail
cd "$(dirname "$0")/.."
export LC_ALL=C.UTF-8
fail() { printf 'ADM-08: %s\n' "$1" >&2; exit 1; }
[[ "${CODESPACES:-}" == true && "${MUZIK_ADM08_CONTAINER:-}" == 1 && "${CODESPACE_NAME:-}" =~ ^[a-zA-Z0-9-]+$ && "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}" == app.github.dev ]] || fail 'Dedicated Codespace required.'
[[ $# == 1 ]] || fail 'Usage: database-review.sh status|backup|restore|initialize-empty'
[[ -f .env && -f vendor/autoload.php && ! -e bootstrap/cache/config.php ]] || fail 'Existing uncached review environment required.'
# No credentials or effective configuration values are printed.
ADM08_EXPECTED_URL="https://${CODESPACE_NAME}-8000.app.github.dev" php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    exit($app->environment("local") && !config("app.debug") && config("app.key")
        && config("app.url") === getenv("ADM08_EXPECTED_URL")
        && config("database.default") === "pgsql"
        && config("database.connections.pgsql.host") === "db"
        && (string) config("database.connections.pgsql.port") === "5432"
        && config("database.connections.pgsql.database") === "muzik_adm08"
        && config("database.connections.pgsql.username") === "muzik_adm08"
        && config("database.connections.pgsql.url") === null ? 0 : 1);
' >/dev/null 2>&1 || fail 'Effective Laravel configuration rejected.'
unset PGSERVICE PGSERVICEFILE PGOPTIONS PGPASSWORD PGPASSFILE PGHOSTADDR PGSSLMODE
export PGHOST=db PGPORT=5432 PGUSER=muzik_adm08 PGDATABASE=muzik_adm08
export PGCONNECT_TIMEOUT=5
# Store outside the git checkout, within Codespaces persistent /workspaces.
umask 077
dir="/workspaces/.muzik-adm08-${CODESPACE_NAME}"
[[ ! -L "$dir" ]] || fail 'Unexpected backup directory symlink.'
mkdir -p -m 700 "$dir"
chmod 700 "$dir"
exec 9>"$dir/operation.lock"
flock -n 9 || fail 'Another recovery operation is active.'
query() { psql -X -v ON_ERROR_STOP=1 -Atqc "$1"; }
objects=$(query "SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname NOT LIKE 'pg_toast%' AND n.nspname NOT LIKE 'pg_temp_%';")
routines=$(query "SELECT count(*) FROM pg_proc p JOIN pg_namespace n ON n.oid=p.pronamespace WHERE n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname NOT LIKE 'pg_toast%' AND n.nspname NOT LIKE 'pg_temp_%';")
[[ "$objects" =~ ^[0-9]+$ && "$routines" =~ ^[0-9]+$ ]] || fail 'Could not inspect database.'
backup="$dir/review.dump"
pgbin=/usr/lib/postgresql/18/bin
require_client() {
    [[ -x "$pgbin/pg_dump" && -x "$pgbin/pg_restore" ]] || fail 'PostgreSQL 18 client required; run bash .devcontainer/upgrade-review-client.sh without rebuilding.'
}

case "$1" in
    status)
        printf 'Database objects: %s; routines: %s\n' "$objects" "$routines"
        if [[ -s "$backup" ]]; then
            require_client
            "$pgbin/pg_restore" --list "$backup" >/dev/null || fail 'Backup archive unreadable.'
            echo 'Persistent backup exists.'
        else
            echo 'No persistent backup found.'
        fi
        ;;
    backup)
        [[ "$objects" != 0 ]] || fail 'Empty database; existing backup left untouched.'
        [[ "$(query "SELECT count(*) FROM users WHERE email NOT LIKE '%@example.invalid' OR name NOT LIKE 'SYNTHETIC %';")" == 0 ]] || fail 'Non-synthetic account detected.'
        [[ "$(query "SELECT count(*) FROM users WHERE email IN ('owner@example.invalid','editor@example.invalid','reviewer@example.invalid','publisher@example.invalid');")" == 4 ]] || fail 'Synthetic accounts incomplete.'
        require_client
        temp=$(mktemp "$dir/review.XXXXXXXX")
        "$pgbin/pg_dump" --format=custom --no-owner --no-privileges --file="$temp"
        "$pgbin/pg_restore" --list "$temp" >/dev/null
        # Preserve previous backup; never overwrite an existing archive.
        saved="$dir/review-$(date -u +%Y%m%dT%H%M%S)-$$.dump"
        if [[ -e "$backup" ]]; then
            ln "$backup" "$saved"
        fi
        mv -f "$temp" "$backup"
        echo 'Persistent backup saved; previous archive preserved if present.'
        ;;
    restore|initialize-empty)
        [[ "$objects" == 0 && "$routines" == 0 ]] || fail 'Database is not empty; no restore or initialization.'
        # Do not race a preview server.
        php -r '$s=@fsockopen("127.0.0.1",8000,$errno,$error,1); exit($s ? 1 : 0);' || fail 'Stop preview server first.'
        if [[ "$1" == restore ]]; then
            require_client
            [[ -f "$backup" && -s "$backup" && ! -L "$backup" ]] || fail 'No usable persistent backup.'
            "$pgbin/pg_restore" --list "$backup" >/dev/null
            "$pgbin/pg_restore" --exit-on-error --single-transaction --no-owner --no-privileges --dbname="$PGDATABASE" "$backup"
            echo 'Backup restored. Verify synthetic login and schema before enabling preview.'
        else
            # Operator must first investigate old Docker volumes; this is not automatic.
            [[ -z "$(find "$dir" -maxdepth 1 -type f -name '*.dump' -print -quit)" ]] || fail 'Backup exists; investigate restore first.'
            [[ ! -e /tmp/muzik-adm08-credentials ]] || fail 'Existing credentials file; preserve it and investigate before initializing.'
            [[ -f public/build/manifest.json && ! -e public/hot ]] || fail 'Built frontend required.'
            php artisan migrate --force
            MUZIK_ADM08_CREDENTIAL_FILE=/tmp/muzik-adm08-credentials php artisan db:seed --class=Adm08ReviewSeeder
            chmod 600 /tmp/muzik-adm08-credentials
            echo 'Synthetic database initialized. Run backup explicitly before rebuild.'
        fi
        ;;
    *) fail 'Unknown action.' ;;
esac
