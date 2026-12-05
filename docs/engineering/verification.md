# Evidence-First Engineering Protocol

Status: approved for implementation by owner. This protocol supplements AGENTS.md; it does not expand product scope, authorize new tools, or imply acceptance.

## Source of truth

Use approved requirements and ADRs for intent; existing schema constraints, types, policies, request validation and service contracts for executable semantics; lockfiles and matching upstream documentation for APIs and tooling; existing Starter Native components and accepted implementation for UI. Tests establish observed behavior, not permission to override approved requirements. Resolve conflicts explicitly; do not silently change contracts to fit implementation.

## Before editing

1. Inspect current repository visibility, main SHA, issue, PR, relevant AGENTS.md and exact files/symbols. Identify approved requirement and acceptance evidence.
2. Trace data from client to request, service, database and response. Identify required, optional and nullable separately; types, allowed values, bounds, normalization, ownership, foreign keys, mutability, authorization, provenance, concurrency and rejection semantics. Consult existing constraints and tests first. Record new or changed domain semantics in canonical schema/specification, not a duplicate dictionary.
3. Identify positive, negative and stale-state tests before implementation. Reuse existing conventions, services and components; implement smallest sufficient diff.
4. If material contract is unclear, stop that change and seek decision; continue independent approved work.

## Deterministic verification

Run these existing scripts with the approved locked runtime when available:
- npm run check:fix (inspect resulting diff; do not accept unrelated changes)
- npm run check
- npm run types:check
- composer lint:check
- composer types:check
- npm run build
- php artisan test tests/Feature/Catalog for catalog changes
- composer ci:check for integrated regression

Use existing npm ci and Composer locked installation. Do not install new tools or dependencies for convenience. Before push, check the exact diff and run applicable preflight when runtime is available. With GitHub-native-only access, disclose preflight unavailable and use CI on the approved branch; commit is not verification. Do not claim local execution.

## Failure handling

Read exact-SHA failing step and bounded relevant logs. For formatter failure use the actual locked formatter output: the existing read-only CI workflow runs the upstream check:fix command after regression failure, prints the resources/js diff, then restores those source paths in the disposable checkout. The original regression failure remains a failure. The diagnostic is not permission to automatically accept lint fixes; inspect each hunk and apply only intended changes. Never guess formatting or blindly retry unchanged failures. If the diagnostic is insufficient, report the missing evidence and use a bounded authorized diagnostic rather than inventing a correction.

Static-analysis errors require actual source/type contracts and diagnostic. Failing data tests require the actual constraint and fixture/validation shape. Do not weaken constraints, skip checks, suppress errors or overwrite baselines to obtain green CI. No secrets or real data in diagnostic logs.

## Review gate

Report exact commit/PR, changed paths, checks performed and outcomes, checks not executed, remaining blockers and decisions. Integrated CI green is Verified only for observed checks; human acceptance remains separate. No deployment, preview, merge, source rights or real data ingestion is authorized by this protocol.
