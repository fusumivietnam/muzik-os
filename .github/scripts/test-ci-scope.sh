#!/usr/bin/env bash
set -euo pipefail

classifier="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/ci-scope.sh"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"
git init -q
git config user.name "Synthetic CI classifier test"
git config user.email "ci@example.invalid"
mkdir -p docs .agents/skills/example .github/workflows
printf 'base\n' > README.md
printf 'base\n' > docs/old.md
git add .
git commit -qm base
base=$(git rev-parse HEAD)

assert_scope() {
  local event="$1" draft="$2" sha="$3" expected="$4" actual
  actual=$(EVENT="$event" DRAFT="$draft" BASE_SHA="$sha" bash "$classifier")
  if [[ "$actual" != "$expected" ]]; then
    printf 'Unexpected scope: %s / %s: expected %s, got %s\n' "$event" "$draft" "$expected" "$actual" >&2
    exit 1
  fi
}

assert_scope pull_request true "$base" $'full=true\nreason=full-required'
printf 'changed\n' >> README.md
printf 'skill\n' > .agents/skills/example/SKILL.md
git add .
git commit -qm docs
assert_scope pull_request true "$base" $'full=false\nreason=draft-markdown-only'
assert_scope pull_request false "$base" $'full=true\nreason=full-required'
assert_scope push true "$base" $'full=true\nreason=full-required'
assert_scope workflow_dispatch true "$base" $'full=true\nreason=full-required'
assert_scope pull_request true '' $'full=true\nreason=full-required'
assert_scope pull_request true invalid-base $'full=true\nreason=full-required'
printf 'workflow\n' > .github/workflows/ci.yml
git add .
git commit -qm workflow
assert_scope pull_request true "$base" $'full=true\nreason=non-documentation-change'
git reset --hard -q "$base"
git mv docs/old.md docs/old.php
git commit -qm rename
assert_scope pull_request true "$base" $'full=true\nreason=non-documentation-change'
git reset --hard -q "$base"
printf 'unknown\n' > 'docs/unknown file.json'
git add .
git commit -qm unknown
assert_scope pull_request true "$base" $'full=true\nreason=non-documentation-change'
printf 'CI classifier: 10 synthetic cases passed\n'
