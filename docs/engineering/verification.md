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
- php artisan test tests/Feature/Catalog for targeted development when available
- composer ci:check for integrated regression locally; CI runs its equivalent static checks and full backend suite once, without a duplicate catalog suite

Use existing npm ci and Composer locked installation. Do not install new tools or dependencies for convenience. Before push, check the exact diff and run applicable preflight when runtime is available. With GitHub-native-only access, disclose preflight unavailable and use CI on the approved branch; commit is not verification. Do not claim local execution.

## Engineering preflight

Owner-approved: use one coherent atomic commit per independently reviewable change, not one commit per file. Prepare all related source, test and documentation edits against the same observed head; validate unique anchors, changed-path allowlist, whitespace and contract consistency before writing. Where GitHub Git Data access exposes a verified base tree, create the complete tree and commit with that parent, then advance only the approved feature branch using an expected-head guard and no force. Inspect readback and changed paths. If the connector cannot establish the base tree, do not construct a partial replacement tree or claim atomicity; use the smallest safe coherent edit and report the limitation.

When an authorized locked runtime exists, execute the existing formatter/fix scripts, inspect their diff, then run applicable lint, formatting, build-generated types, static analysis and targeted tests before pushing. Use the dependency ordering below. Without that runtime, static source review is not formatter or test evidence: use existing early CI gates as the first executable preflight and the locked formatter diagnostic on failure. Do not introduce a new workflow, hook package, service, runtime or expense to bypass this limitation.

Preflight checklist: exact base/head and approved scope; bounded file diff and generated-file exclusions; nullable/type and route/prop consistency; formatter-generated changes reviewed; relevant positive/negative tests; one integrated verification per coherent change. Do not trigger redundant runs by splitting related edits when atomic delivery is available. Never retry unchanged deterministic failures. Record recurring failure classes and prevention in the existing relevant skill or protocol only, and use actual evidence to assess improvement. CI #223 on LEGAL-PUBLICATION exposed a long generic type declaration that differed from locked frontend formatting; CI #224 verified the actual formatter patch. Prefer existing formatted declaration patterns and check them with the locked formatter when available; this reduces risk but cannot guarantee formatting without execution.

## Failure handling

Read exact-SHA failing step and bounded relevant logs. For formatter failure use the actual locked formatter output: the existing read-only CI workflow runs the locked formatter after its static gate fails, prints source diffs and restores tracked paths in the disposable checkout. The original regression failure remains a failure. The diagnostic is not permission to automatically accept lint fixes; inspect each hunk and apply only intended changes. Never guess formatting or blindly retry unchanged failures. If the diagnostic is insufficient, report the missing evidence and use a bounded authorized diagnostic rather than inventing a correction.

Static-analysis errors require actual source/type contracts and diagnostic. Failing data tests require the actual constraint and fixture/validation shape. Do not weaken constraints, skip checks, suppress errors or overwrite baselines to obtain green CI. No secrets or real data in diagnostic logs.

## Review gate

Report exact commit/PR, changed paths, checks performed and outcomes, checks not executed, remaining blockers and decisions. Integrated CI green is Verified only for observed checks; human acceptance remains separate. No deployment, preview, merge, source rights or real data ingestion is authorized by this protocol.

## Incremental CI and recovery

The single CI workflow classifies the entire PR diff against its base, not just the last commit. Only a nonempty Markdown-only diff on a draft PR may skip runtime checks. Unknown paths, workflow changes, ready PRs, main pushes and manual runs require full checks. Record actual checkout SHA, scope, skipped steps and cache hit; a documentation-only pass is not full verification. Before acceptance require full regression at the current PR head and verify main after merge. Manual dispatch becomes available when the workflow is present on the default branch; connector access may not support dispatch. Never create empty commits or rerun another SHA as evidence. Preserve existing download caches; Chromium binary cache is an experiment keyed by runner platform and lockfile, with locked install and OS dependencies still enforced. Measure restore/install duration before retaining it. No cached test results or persistent database cache.

## Learning loop

Detect → diagnose → correct → verify → learn → prevent. Record material repeated failure classes and exact evidence in the Issue/PR, then improve the relevant executable test or skill. Prefer one atomic commit per coherent change, inspect exact readback, and use locked runtime diagnostics rather than guessing. PHPStan list types require sequential keys; use explicit normalization where necessary. Avoid JavaScript replacement-string interpolation for source patches; use literal callbacks and unique anchors. Missing CI evidence blocks verification, not unrelated approved analysis or recovery work; owner authorization is required for any dependency exception. Never conflate merge with verification.

CI dependency ordering: run PHP formatting and frontend lint/format first. The locked Vite build generates Wayfinder actions/routes (`formVariants: true`); run TypeScript checking after this prerequisite. Keep PHPStan after application preparation/build until its independence is verified. CI #152 exposed missing generated types when checks were moved before build; do not suppress TS2307 or commit generated files to fix ordering.

## Dependency and release verification

Full CI requires successful Composer locked audit and npm audit at moderate severity or higher. Audit failures, including registry or network failures, must be diagnosed rather than ignored. Do not manually fabricate lockfiles or suppress advisories. Use a compatible minimal resolver update in an isolated checkout, review the resulting dependency changes, then verify the committed lockfile with full regression. A clean audit is evidence at the time of the check, not a guarantee of security.

For MVP release review ([HARD-01–06](https://github.com/fusumivietnam/muzik-os/issues/24)), distinguish automated evidence from operational authorization. Existing synthetic concurrent discovery checks and 54 locked visual baselines do not establish production capacity or comprehensive accessibility. Before publication, separately verify approved source rights, legal notices, retention/erasure procedures, trusted proxies, TLS/session settings, production-like resource limits, backup integrity and isolated restore with measured recovery objectives. Until these gates are accepted, keep correction intake disabled outside synthetic testing and do not deploy or ingest real data. Record actual results and outstanding gates in the delivery Issue/PR, not in a parallel status store.


## Publication acceptance checklist

The HARD-03 readiness review is not legal approval. The current public route contract in `routes/web.php` has discovery and listening routes and gated corrections, and dedicated fail-closed legal notice routes introduced by PR #27; approved notice content remains pending. Fortify registration is disabled. The authenticated profile deletion route in `routes/settings.php` does not demonstrate a complete erasure procedure for catalog history or backups.

| Gate | Evidence required before publication |
| --- | --- |
| Legal notices | Owner-approved operator identity, contact and applicable jurisdiction, privacy and terms text, rights/takedown contact and accessible public navigation to those notices. Do not invent operator details or promise compliance. |
| Source rights | Separate documented approval of each real source and permitted fields, assets, attribution, reuse and revocation handling; no real ingestion under this issue. |
| Personal data | Inventory of account, correction, session, log and backup data; approved retention periods, access and erasure procedure reconciling immutable audit history, foreign keys and backup retention; verify with synthetic cases before enabling intake. |
| Operational recovery | Existing PostgreSQL 18 CI logical dump/restore verifies archive integrity, six synthetic table counts and row content digests in a separate database, plus schema equality after PostgreSQL replay; no backup artifact is published. Production-like workload, backup encryption/access/retention, integrity and measured RPO/RTO require separately authorized environment and evidence. |
| Accessibility | Existing responsive tests at 320, 390 and 1440 px, keyboard focus and accessible names, status feedback, light/dark and locked visual regression are partial evidence. Human keyboard, screen-reader, contrast and zoom review against WCAG 2.2 AA target remains required; no certification implied. |

Keep public intake disabled, no real data, no deployment until applicable gates are approved. Implementation review may proceed independently of publication authorization. Record exact-SHA results in the delivery PR.
