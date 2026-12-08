#!/usr/bin/env bash
set -euo pipefail

full=true
reason=full-required
if [[ "${EVENT:-}" == pull_request && "${DRAFT:-}" == true && -n "${BASE_SHA:-}" ]]; then
  changed=$(mktemp)
  trap 'rm -f "$changed"' EXIT
  if git diff --name-only --no-renames -z "$BASE_SHA" HEAD > "$changed" && [[ -s "$changed" ]]; then
    full=false
    reason=draft-markdown-only
    while IFS= read -r -d '' path; do
      case "$path" in
        README.md|AGENTS.md|docs/*.md|.agents/skills/*.md) ;;
        *) full=true; reason=non-documentation-change; break ;;
      esac
    done < "$changed"
  fi
fi
printf 'full=%s\nreason=%s\n' "$full" "$reason"
