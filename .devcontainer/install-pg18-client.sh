#!/usr/bin/env bash
# Official PostgreSQL APT repository, scoped signing key.
set -euo pipefail
. /etc/os-release
[[ "$ID" == debian && "$VERSION_CODENAME" == bookworm ]] || { echo 'Expected Debian Bookworm.' >&2; exit 1; }
install -d -m 0755 /usr/share/postgresql-common/pgdg
curl --fail --silent --show-error --location https://www.postgresql.org/media/keys/ACCC4CF8.asc -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc
printf 'deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main\n' > /etc/apt/sources.list.d/muzik-pgdg.list
apt-get update
apt-get install -y --no-install-recommends postgresql-client-18
/usr/lib/postgresql/18/bin/pg_dump --version
/usr/lib/postgresql/18/bin/pg_restore --version
