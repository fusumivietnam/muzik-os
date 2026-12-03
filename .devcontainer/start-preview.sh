#!/usr/bin/env bash
# Start only the already-initialized, explicitly opted-in review environment.
set -euo pipefail
cd "$(dirname "$0")/.."
skip() { printf 'ADM-08: %s\n' "$1"; exit 0; }
[[ "${CODESPACES:-}" == true && "${MUZIK_ADM08_CONTAINER:-}" == 1 ]] || skip 'Not a review Codespace.'
[[ "${CODESPACE_NAME:-}" =~ ^[a-zA-Z0-9-]+$ && "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}" == app.github.dev ]] || skip 'Unexpected preview domain.'
expected_url="https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}"
marker=storage/adm08-autostart.key
[[ -f .env && -f vendor/autoload.php && -f public/build/manifest.json && ! -e public/hot && ! -e bootstrap/cache/config.php ]] || skip 'Bootstrap/build not ready; no initialization attempted.'
command -v flock >/dev/null || skip 'flock unavailable; start manually.'
# Check the effective Laravel config and existing synthetic accounts without mutations.
if ! ADM08_EXPECTED_URL="$expected_url" php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (! $app->environment("local") || config("app.debug") || ! config("app.key")
        || config("app.url") !== getenv("ADM08_EXPECTED_URL")
        || rtrim(asset(""), "/") !== getenv("ADM08_EXPECTED_URL")
        || config("session.secure") !== true
        || config("database.default") !== "pgsql"
        || config("database.connections.pgsql.host") !== "db"
        || (string) config("database.connections.pgsql.port") !== "5432"
        || config("database.connections.pgsql.database") !== "muzik_adm08"
        || config("database.connections.pgsql.username") !== "muzik_adm08"
        || config("database.connections.pgsql.url") !== null) { exit(1); }
    foreach (["owner", "editor", "reviewer", "publisher"] as $role) {
        if (! App\Models\User::query()->where("email", $role."@example.invalid")->where("name", "SYNTHETIC ".$role)->where("catalog_role", $role)->exists()) { exit(1); }
    }
' >/dev/null 2>&1; then
    skip 'Review configuration/accounts not ready; no initialization attempted.'
fi
if [[ "${1:-}" == --enable ]]; then
    # Operator must first verify port 8000 is Private in the Ports panel.
    (umask 077; printf '%s\n' "$CODESPACE_NAME" > "$marker")
elif [[ $# -ne 0 ]]; then
    skip 'Unsupported argument.'
fi
[[ -f "$marker" && "$(cat "$marker")" == "$CODESPACE_NAME" ]] || skip 'Auto-start not enabled. Verify port 8000 is Private, then run bash .devcontainer/start-preview.sh --enable.'
# Lock concurrent start attempts. No background polling or keep-alive.
umask 077
exec 9>storage/adm08-start-lock.key
flock -n 9 || skip 'Another start attempt is running.'
if php -r '$s = @fsockopen("127.0.0.1", 8000, $errno, $error, 1); exit($s ? 0 : 1);'; then
    skip 'Port 8000 already in use; existing process left unchanged.'
fi
log="$(mktemp /tmp/muzik-adm08-server.XXXXXXXX)"
nohup php artisan serve --host=0.0.0.0 --port=8000 </dev/null >"$log" 2>&1 9>&- &
pid=$!
for attempt in {1..10}; do
    if curl -fsS --max-time 2 -o /dev/null http://127.0.0.1:8000/up; then
        printf 'ADM-08: server ready. Verify port 8000 remains Private. Log: %s\n' "$log"
        exit 0
    fi
    kill -0 "$pid" 2>/dev/null || break
    sleep 1
done
skip "Server readiness not confirmed; inspect $log. No automatic retry."
