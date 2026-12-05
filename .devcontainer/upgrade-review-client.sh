#!/usr/bin/env bash
# Install the matching PostgreSQL client, without rebuilding the current database.
set -euo pipefail
[[ "${CODESPACES:-}" == true && "${MUZIK_ADM08_CONTAINER:-}" == 1 && "$(id -u)" == 0 ]] || { echo 'Dedicated review Codespace root required.' >&2; exit 1; }
bash "$(dirname "$0")/install-pg18-client.sh"
