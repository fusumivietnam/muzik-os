#!/usr/bin/env bash
# Explicit operator-only recovery of lost synthetic review credentials.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${CODESPACES:-}" == true && "${MUZIK_ADM08_CONTAINER:-}" == 1 && "${CODESPACE_NAME:-}" =~ ^[a-zA-Z0-9-]+$ && "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}" == app.github.dev ]] || { echo 'Dedicated review Codespace required.' >&2; exit 1; }
[[ "$#" == 1 && "$1" == --reset-lost-synthetic-passwords ]] || { echo 'Explicit --reset-lost-synthetic-passwords required.' >&2; exit 1; }
[[ -f .env && -f vendor/autoload.php && ! -e bootstrap/cache/config.php ]] || exit 1
umask 077
ADM08_EXPECTED_URL="https://${CODESPACE_NAME}-8000.app.github.dev" php -r '
    $path = "/tmp/muzik-adm08-credentials";
    try {
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (!$app->environment("local") || config("app.debug") || !config("app.key")
            || config("app.url") !== getenv("ADM08_EXPECTED_URL")
            || config("session.secure") !== true
            || config("database.default") !== "pgsql"
            || config("database.connections.pgsql.host") !== "db"
            || (string) config("database.connections.pgsql.port") !== "5432"
            || config("database.connections.pgsql.database") !== "muzik_adm08"
            || config("database.connections.pgsql.username") !== "muzik_adm08"
            || config("database.connections.pgsql.url") !== null
            || file_exists($path) || is_link($path)) {
            throw new RuntimeException("Review guard rejected.");
        }
        Illuminate\Support\Facades\DB::transaction(function () use ($path) {
            $users = App\Models\User::query()->lockForUpdate()->get()->keyBy("email");
            $roles = ["owner", "editor", "reviewer", "publisher"];
            if ($users->count() !== count($roles)) {
                throw new RuntimeException("Unexpected account count.");
            }
            foreach ($roles as $role) {
                $u = $users->get($role."@example.invalid");
                if (!$u || $u->name !== "SYNTHETIC ".$role || $u->catalog_role !== $role || !$u->hasVerifiedEmail()
                    || $u->two_factor_secret !== null) {
                    throw new RuntimeException("Unexpected synthetic account.");
                }
            }
            $handle = fopen($path, "x");
            if ($handle === false) { throw new RuntimeException("Credential file unavailable."); }
            try {
                if (!chmod($path, 0600) || (fileperms($path) & 0777) !== 0600) {
                    throw new RuntimeException("Credential file permissions rejected.");
                }
                foreach ($roles as $role) {
                    $u = $users->get($role."@example.invalid");
                    $password = Illuminate\Support\Str::random(48);
                    $u->password = $password;
                    $u->saveOrFail();
                    $line = $u->email.": ".$password.PHP_EOL;
                    if (fwrite($handle, $line) !== strlen($line)) {
                        throw new RuntimeException("Credential write failed.");
                    }
                }
                if (!fflush($handle)) { throw new RuntimeException("Credential flush failed."); }
            } finally {
                fclose($handle);
            }
        });
        echo "Synthetic passwords recovered. Inspect /tmp/muzik-adm08-credentials privately; backup again after successful login.".PHP_EOL;
    } catch (Throwable $e) {
        echo "ADM-08: recovery failed. No automatic retry; preserve any partial file and inspect locally.".PHP_EOL;
        exit(1);
    }
' 2>/dev/null
