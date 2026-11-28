# Publication & Authorization — proposal

Status: owner approved schema and internal implementation; verification pending CI. Issue #9. MUS-05/07/08/09/10; BR-03/05/06/07; AT-04/05. Existing User/Fortify verified-email authentication remains intact. No public registration, actual account provisioning, real ingestion, public catalog routes or deployment.

## Authorization matrix

Use Laravel Policies and Gates, explicit server authorization on every command and query. Authentication and verified email are necessary but not sufficient. No unconditional administrator Gate::before bypass. Proposed single nullable catalog_role column on users, constrained vocabulary editor/reviewer/publisher/owner; NULL has no catalog privileges. Existing users default NULL. Owner is a catalog role, not GitHub owner or infrastructure administrator.

| Action | Guest / unassigned | Editor | Reviewer | Publisher | Owner |
| --- | --- | --- | --- | --- | --- |
| Public eligible projection (future) | Yes | Yes | Yes | Yes | Yes |
| Internal catalog/evidence read | No | Yes | Yes | Yes | Yes |
| Prepare draft/submit revision | No | Yes | No | No | Yes |
| Decide verification | No | No | Yes | No | Yes |
| Record approved rights decision | No | No | No | No | Yes |
| Publish / withdraw | No | No | No | Yes | Yes |
| Change catalog roles | No | No | No | No | Separate owner provisioning approval |

Owner may act in multiple capacities for solo operation, but verification and publication are separate explicit commands with separate records. No automatic approval on edit. Independent second reviewer not mandatory in MVP; acknowledge self-review risk and record actor; if future policy requires two people, enforce separately. No role assignment UI or endpoint in this slice; no role in mass assignment, settings payload, registration or public serialization. Test-only roles via factories. Actual initial owner provisioning needs separate approval. Role checked inside transaction with user row lock; deny revoked or unverified user. No public correction submission or review UI yet.

## Lifecycle and separation

Draft and review are revision states, not public entity visibility. Public reads only a currently eligible published immutable revision; editing a draft does not expose it or automatically withdraw an unchanged eligible prior revision.

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Submitted
    Submitted --> Accepted: explicit review
    Submitted --> Rejected: explicit review
    Accepted --> Published: explicit publication gate
    Published --> Withdrawn: explicit withdrawal
    Published --> Superseded: atomic replacement
```

Use append-only event records for transitions; current state derived from events ordered by sequence. Rejected/withdrawn/superseded revisions not republished; create new revision. Verification of a claim is separate from acceptance of an entity revision. Claim verification targets immutable snapshot of exact claim, evidence set, source references and applicable source-rights decision IDs. Supported != verified. New evidence/dispute or changed source facts invalidates affected current verification; no stale approvals. Rights changes or expiry invalidate public eligibility immediately, even if historical publication event remains. Unknown, denied, ambiguous, expired, or missing rights fail closed. No rights inference from public URL. No automated truth selection, deletion, merge, or real source approval.

## Schema proposal

Retain 13 catalog tables. Add nullable catalog_role to users; no migration of existing users into roles. Four new tables (candidate names) plus narrowly scoped extensions to source_rights. Bigint IDs; UTC timestamps; restricted FKs; nonblank reasons; bounded payloads. JSONB snapshots are typed fixed-schema value projections, never arbitrary model names or executable instructions.

| Table | Candidate columns |
| --- | --- |
| catalog_revisions | id, artist_id/release_id/recording_id nullable FKs XOR exactly one; revision_no positive; created_by FK users; payload jsonb NOT NULL; content_sha256 char(64); created_at |
| claim_verifications | id, credit_id/metadata_claim_id nullable FKs XOR exactly one; reviewer_id FK users; decision accepted/rejected; reason text; claim_snapshot jsonb; evidence_snapshot jsonb; evidence_digest char(64); decided_at |
| catalog_revision_verifications | revision_id FK, verification_id FK; composite PK; immutable association manifest |
| catalog_revision_events | id, revision_id FK; sequence positive; action submitted/accepted/rejected/published/withdrawn/superseded; actor_id FK users; reason text; occurred_at; UNIQUE(revision_id,sequence) |

source_rights: proposed additional recorded_by nullable FK users for legacy compatibility, supersedes_id nullable self FK, reason nullable text. Existing rows without actor remain ineligible for actual publication. New decisions require authorized owner, same source/scope predecessor, explicit reason, nonforking chain, no cycles; lock source while recording. Resolve latest effective decision in single nonbranching chain; reject ambiguous history, future decisions, expired allowance, missing authority. No reliance on existing conservative hasUnambiguousRecordedAllowance as a real rights authorization. Actual source-rights approval remains outside this task; synthetic tests only.

```mermaid
erDiagram
    USERS ||--o{ CATALOG_REVISIONS : creates
    USERS ||--o{ CLAIM_VERIFICATIONS : reviews
    USERS ||--o{ CATALOG_REVISION_EVENTS : acts
    USERS o|--o{ SOURCE_RIGHTS : records
    ARTISTS o|--o{ CATALOG_REVISIONS : targets
    RELEASES o|--o{ CATALOG_REVISIONS : targets
    RECORDINGS o|--o{ CATALOG_REVISIONS : targets
    CREDITS o|--o{ CLAIM_VERIFICATIONS : targets
    METADATA_CLAIMS o|--o{ CLAIM_VERIFICATIONS : targets
    CATALOG_REVISIONS ||--o{ CATALOG_REVISION_VERIFICATIONS : includes
    CLAIM_VERIFICATIONS ||--o{ CATALOG_REVISION_VERIFICATIONS : supports
    CATALOG_REVISIONS ||--o{ CATALOG_REVISION_EVENTS : history
```

Partial unique indexes per entity/revision_no; target indexes; verification target/decided_at indexes, event revision/sequence and actor indexes. Immutable revisions, verification snapshots, manifest and events enforced by domain services plus database UPDATE/DELETE guards; no generic CRUD for these tables. No cascade. Digest computed from deterministic canonical encoding (sorted object keys, ordered evidence IDs, normalized numeric/date types, versioned schema); recompute and compare exact snapshots as well as digest. Snapshot includes claim ID/value, evidence ID/stance/locator/source ID and relevant source metadata; no secrets/private raw documents. No source-rights snapshot substitutes for live eligibility. Manifest finalized before submission; no adding rows after submission. Verification records reference exact target; ensure each included verification belongs to projected entity or eligible explicitly linked entity; cannot attach unrelated claim as proof.

## Public projection contract (future)

Typed immutable revision payload includes entity ID and approved scalar claim values only, explicit credit references, optional values omitted unless verified. Mandatory display_name/title must match accepted current metadata claim. Credits must match accepted current claim, have a supporting evidence row, no unresolved dispute and eligible rights for every relied-on source. For this slice disputes block publication even if reviewer accepts; resolution workflow later. Require reference_metadata and factual_extraction permissions for published facts/citations; no quote/artwork/audio. Source title/locator may later be exposed only via allowlisted safe public fields when permitted; the initial eligibility projection omits citation display entirely, never decision references, reviewer IDs, internal notes, emails, raw evidence or arbitrary URI. No automatic provider fetch. Source evidence edits cannot affect published text directly; they can invalidate eligibility. Public projection rechecks live rights and evidence at read time and omits invalid revision entirely (fail closed). No cache that outlives rights expiry or invalidation.

Artist/Release/Recording links must resolve eligible published targets. Billing, aliases and tracklist provenance not modeled yet: omit these from public payload until separate relationship evidence contract; do not leak unverified links or invent complete releases. For a future complete Release page, verified tracklist and billing are explicit remaining blockers. Public routes, search, sitemap, SSR and listening are later scopes. This slice implements eligibility/service contracts only after schema approval, not public exposure.

## Transactions and concurrency

Use explicit Laravel action/service methods and policies; no new package. Each service operation uses a PostgreSQL transaction-scoped catalog-wide advisory lock (721901, 1), then locks fresh actor and relevant entity/claim/source rows. This deliberately serializes the initial internal service slice, including eligibility reads, instead of fine-grained multi-entity lock ordering; future mutations must participate in the same protocol. Reassess contention before public exposure. All future mutations of evidence/source/rights and relevant core claims must participate in same lock protocol; no bypass through generic update endpoint. Re-read snapshots, current event sequence and rights inside lock; reject stale expected revision/event sequence with domain conflict (future HTTP 409). No partial state if any gate fails. At most one effective published revision per entity: serialize publish via entity lock, require previous publication superseded in same transaction; DB guard/constraint trigger or dedicated active pointer if implementation review finds service-only enforcement insufficient. Proposal chooses no extra pointer table; latest publication event and supersession are derived, fail closed if multiple active revisions detected. Do not use max revision number alone as publication authority. No public reads until concurrency and visibility acceptance verified. Withdrawal retains history, never deletes. Public projection uses consistent transaction snapshot plus rights evaluation clock.

## Acceptance (tests written; CI pending)

- PUB-01: guest, unverified and unassigned denied internal access/mutations; editor cannot decide/publish; reviewer cannot publish; publisher cannot verify; owner commands separate; role tampering via profile/mass assignment denied. No public registration regression.
- PUB-02: draft/submitted/rejected revisions never eligible; accepted != published; illegal transition rejected; publication actor/reason recorded; append-only history; no mutation of submitted manifest or snapshots.
- PUB-03: exact claim/evidence verification; support alone not verified; wrong claim, missing evidence, dispute, stale evidence or source change blocks eligibility; canonical digest stable across equivalent key order; changed value invalidates.
- PUB-04: rights missing/denied/expired/ambiguous/wrong scope blocks; synthetic explicit authorized allowance only; predecessor scope mismatch/fork rejected; revocation/expiry after publish fails closed. No actual rights approval.
- PUB-05: publish with valid synthetic title/name and required dependencies; draft edits do not leak, old eligible revision remains; replacement supersedes atomically; withdrawal blocks; no private actor/rights fields or unpublished relationships in projection. Public endpoints remain absent.
- PUB-06: stale expected event sequence and competing publication rejected, rollback on failed gate; exercise real PostgreSQL concurrent connections where feasible, not merely sequential simulation; document any unexecuted concurrency tests. No production database.
- PUB-07: audit integrity, FK/XOR and event sequence constraints; no automatic role grant, no default real users/catalog; no external calls, no source ingestion, no deploy.

## Approved implementation and limits

Owner approved role vocabulary/single-role owner exception; four tables plus users/source_rights extensions; immutable revisions/verification manifests and events; fail-closed rights resolution and live eligibility; public relationship fields deferred until provenance support; synthetic acceptance PUB-01–07. Implementation chooses conservative immutable drafts assembled from existing accepted rights-eligible verifications; pre-verification editing of core data remains a separate future catalog administration slice. Legacy rights chains are denied rather than automatically repaired. The concurrency test probes a separate PostgreSQL connection for advisory lock contention; it is not a full simultaneous publication race test. No external/public projection endpoint. Actual provisioning, UI, public routes, ingestion, correction/review workflow beyond verification commands, and deployment require later separate approval. Schema approval does not authorize production role changes.
