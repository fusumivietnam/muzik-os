#!/usr/bin/env bash
# A bounded, idempotent start on container start and IDE attachment.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${CODESPACES:-}" == true && "${MUZIK_ADM08_CONTAINER:-}" == 1 && "${CODESPACE_NAME:-}" =~ ^[a-zA-Z0-9-]+$ ]] || exit 0
umask 077
dir="/workspaces/.muzik-adm08-${CODESPACE_NAME}"
[[ ! -L "$dir" ]] || exit 1
mkdir -p -m 700 "$dir"
chmod 700 "$dir"
# Preserve a small bounded diagnostic per lifecycle event, no config or secrets.
case "${1:-}" in
    start|attach) event="$1" ;;
    *) exit 1 ;;
esac
log="$dir/lifecycle-$event.log"
[[ ! -L "$log" ]] || exit 1
{
    printf 'ADM-08 lifecycle %s UTC %s\n' "$event" "$(date -u +%FT%TZ)"
    bash .devcontainer/start-preview.sh
} >"$log" 2>&1
cat "$log"
