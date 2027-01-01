# OPS-READINESS — R4 operational readiness

Preparation authorized in [Issue #28](https://github.com/fusumivietnam/muzik-os/issues/28). Owner-approved single-VPS architecture, resource budget, bounded synthetic workload and recovery targets; technical readiness work is authorized in existing isolated GitHub CI only. No authorization to provision, deploy, run external workload or access a host. Canonical release gates remain in [verification](verification.md#publication-acceptance-checklist); legal/privacy decisions remain in [LEGAL-PUBLICATION](../content/legal-publication.md) and Issue #26.

## OPS-01 — runtime inventory

Repository evidence at main 8793168: CI #230 passed; workflow selects PHP 8.5, Node 24, PostgreSQL 18 and locked Composer/npm dependencies. Composer manifest declares PHP ^8.3 and Laravel ^13.17; the tested locked runtime is the candidate, not a claim about all supported versions. Node is a build requirement; no persistent Node server proposed absent a separately approved SSR requirement. Build from exact reviewed SHA, locked dependencies and Vite assets; serve public document root only. Never run the development server or dev bootstrap as production service. Runtime image, extensions, OS, patch policy, domain, host storage and network remain unknown.

.env.example is local development only (debug true, HTTP localhost, database sessions/cache/queue, log mail). config/database.php falls back to SQLite absent DB_CONNECTION; explicitly select PostgreSQL. bootstrap/app.php exposes /up and contains no explicit trusted-proxy configuration. /up is an application boot check, not proof of database readiness. No evidence of production host configuration or access.

## OPS-02 — approved architecture and proposed security controls

One VPS (4 vCPU, 6 GB RAM, 55 GB disk); candidate topology: HTTPS reverse proxy -> Laravel application runtime -> private PostgreSQL 18. Coolify remains a candidate control plane, not installed or authorized by this issue. Prefer database cache/session and no new Redis, SSR, search service or workers until measured need. Queue worker/scheduler only if actual approved workflows require them; verify mail transport for internal account verification/recovery before enabling it, no public registration.

| Control | Proposed acceptance evidence in separately authorized environment |
| --- | --- |
| TLS and proxy | Valid certificate, HTTP redirect, correct HTTPS URLs, trusted proxy addresses/headers restricted to actual topology; direct origin and spoofed forwarded headers cannot bypass policy |
| Runtime | APP_ENV=production, APP_DEBUG=false, correct APP_URL, existing stable APP_KEY stored outside GitHub; no debug traces or .env exposure; no secret values in evidence |
| Session | Secure, HttpOnly session cookie, SameSite Lax candidate, host-only domain unless justified; review session encryption and approved lifetime/cleanup; test login/logout, CSRF and proxy behavior |
| Network/database | No publicly reachable database port; explicit pgsql connection, non-superuser application role, restricted migration/backup privileges; verify transport appropriate to actual network; do not rely on sslmode=prefer as proof of encryption |
| Internal access | Named authorized operator accounts, verified email, role matrix, no public registration, no shared credentials or automatic role grants |
| Publication | Empty legal configuration until approved copy; correction intake disabled in production; source-rights gate intact; no draft/private catalog exposure |

## OPS-03 — approved resource budget and workload targets

Planning allocations in GB (not measured, not container settings; reconcile actual usable bytes and decimal/GiB units before applying):

| Component | RAM budget | Disk budget |
| --- | ---: | ---: |
| OS, proxy, control plane | 1.2 | 10 |
| Laravel runtime | 1.5 | 8 |
| PostgreSQL incl. connection overhead | 1.8 | 15 |
| Logs and temporary build/restore space | 0.5 | 7 |
| Unallocated reserve | 1.0 | 15 |
| Total | 6.0 | 55 |

CPU shared across four vCPUs; candidate steady-state budget <=70% aggregate CPU, no sustained swapping/OOM, at least 1 GB available RAM and 15 GB available disk after representative operations. Avoid concurrent builds and restore drills on a constrained host. Measure control-plane overhead first; if budget fails, reduce concurrency or reconsider topology, not silently purchase capacity. Local disk reserve is not an off-host backup.

Proposed initial synthetic dataset: 1,000 artists / 2,000 releases / 10,000 recordings with coherent synthetic claims, credits and eligible revisions. Use existing bounded search and authorized fixtures only. Confirm generator feasibility, size and query distributions before implementation. Workload mix: 40% search, 30% detail, 20% listing, 10% home; separate warm/cold phases and authorized admin smoke, no real user traffic. Candidate progression 1, 5, 10 concurrent clients, 60-second warmup and 5-minute measured stage each, fixed request pacing below existing throttle per client. Do not distribute identities to evade throttling. Record actual request rate, sample count, p50/p95/p99, expected 429 separately, unexpected errors, CPU/RAM/disk, database connections and slow queries. Candidate p95 <=500 ms for successful server requests, unexpected error rate <1%, zero unexpected 5xx, no resource exhaustion. Not a public SLA. Abort on unexpected 5xx, OOM, sustained CPU >90%, available RAM <0.5 GB, free disk <10 GB, wrong target or privacy leak. No external load service; select existing deterministic runtime tools only after environment approval.

### CI-only bounded workload subset

Use the existing synthetic published visual fixtures and Playwright local server, without new dependencies. The guest smoke exercises 10 requests at each of 1, 5 and 10 concurrency (30 total measured requests), using the approved 40/30/20/10 mix and one existing CI cache namespace. Assert HTTP 200 and synthetic content for non-home responses; report elapsed time and nearest-rank p50/p95/p99 per stage. These are client-observed latency samples, not server-only timings, and the small sample cannot demonstrate tail latency or capacity. Do not enforce a VPS latency threshold in the shared runner. The existing PHP development server is not representative of a production worker topology. The full 1,000/2,000/10,000 dataset and paced multi-minute production-like workload remain subject to generator feasibility, resource limits and separate environment authorization; do not claim they were exercised by this smoke.

## OPS-04 — recovery and rollback runbook

Owner-approved target RPO 24 hours and RTO 4 hours for initial MVP; achievement requires measured restore. Daily logical backup with approved planning retention of 7 daily copies remains subject to privacy, destination and storage approval. Require encrypted off-host copy in a separately approved destination, access control and integrity digest; no backup artifact or credentials in public GitHub. CI logical dump/restore checks archive integrity, six synthetic table counts and row digests, and schema equality after PostgreSQL replay; partial evidence only.

Before an authorized release: identify exact known-good SHA/image and database schema, verify backup and restore point, ensure sufficient disk, review migration compatibility and rollback plan. Abort if backup or restore evidence missing. In an isolated approved restore environment, validate archive integrity, restore to a new database with no public exposure, check schema/migrations, row counts, foreign keys, representative published/withdrawn snapshots, credits/provenance, roles and correction gates; run functional smoke. Measure from incident declaration to usable service and record data age. Never overwrite live database as a test. Reconcile erasure/retention and rights revocation after restore before exposing restored data. Securely retain or dispose of test artifacts only under approved policy.

Rollback decision: stop release on failed health/security/data smoke or unacceptable resource use; prefer previous compatible application image, do not blindly reverse migrations. If incompatible schema, stop and seek owner-approved recovery choice; restore to isolated target first. No destructive commands or production actions authorized here.

## OPS-05 — observability and incident response

Reuse application logs, existing /up, proxy access/error logs and host/database metrics where available; no external monitoring service or secret-bearing diagnostic output. Propose restricted database readiness probe and representative read-only synthetic smoke; /up alone insufficient. Record timestamp, SHA, request/error category and resource signal without personal data, cookies, credentials or private evidence. Approve log rotation, retention, access and notification owner before operation. Candidate alert thresholds: repeated failed health checks, unexpected 5xx, resource thresholds in OPS-03, failed backup or overdue recovery point. Incident sequence: detect -> assess scope -> contain using separately authorized controls -> preserve restricted evidence -> recover/verify -> review and record sanitized outcome. No automatic deploy or destructive remediation.

## OPS-06 — release review matrix

| Gate | Existing evidence | Required remaining evidence |
| --- | --- | --- |
| Application regression | PR #27 CI #228 and main #230 success | Exact release SHA full CI, security audit and human acceptance |
| Legal/privacy/source rights | Fail-closed framework; Issue #26 remains open | Approved notices, operator, retention/erasure, rights per source |
| Accessibility | Automated keyboard/responsive tests and locked visual baseline | Human keyboard, screen reader, contrast, zoom and actual approved legal copy review |
| Runtime/security | Repository defaults and candidate controls above | Actual environment inventory, TLS/proxy/session/role/network checks |
| Capacity | Bounded synthetic CI discovery checks | Approved representative workload on authorized environment, measured budgets |
| Recovery | CI synthetic logical restore counts, row digests and replayed schema comparison | Approved destination/retention/RPO/RTO, isolated integrity and recovery drill |
| Release | No deployment authorization | Explicit owner authorization, rollback readiness, responsible operator and recorded evidence |

## Decisions and next step

Resource/workload targets, RPO/RTO, planning retention and single-VPS topology are approved; destination, privacy retention rules and operator responsibilities remain decisions. Confirm environment authorization separately; no secret or private infrastructure data in public issues. D2/D3/D4 legal/privacy/source rights remain independent blockers. This document is a preparation artifact; tasks/acceptance and live evidence belong in Issue #28 and its PR. No host access, deployment or production operational verification has occurred under this issue. CI evidence is recorded in the delivery PR.
