# Music Credits, Evidence & Provenance — schema proposal

Status: **Approved for migrations, models, factories and tests by owner**. Issue #5. Depends on Core Catalog merged PR #4, main CI #9. MUS-04/05/10, BR-02/03/07, AT-02. No real data, publication, user-facing endpoints, source-rights grant or deployment.

## Domain rules

- A credit is a claim that an Artist performed a defined role on one Recording or Release. Billed artists from the core catalog are presentation associations, not evidence of any particular role.
- Role is a controlled vocabulary with stable machine code and human label. Multiple roles per contributor/target are legitimate. Same contributor + role + exact target is one claim, not one row per source. A source spelling may differ; do not merge Artist identities from text. Preserve original role/credited-name wording in citation metadata if permitted.
- Recording credit is attached to the recording, not duplicated across all release placements; release credit is edition-specific, not inherited by tracks. A release-level credit cannot prove a recording-level credit. Work/composition authorship, track-specific credits and contributor organizations outside existing Artist identity are deferred. A composer role on a recording represents only a sourced credit on that recording, not a composition identity or rights ownership assertion.
- Evidence is a source-specific observation with precise locator and stance (supports/disputes/mentions). Many evidence rows can refer to a single claim; one source can refer to many claims. Source existence, repetition, or mention alone is not verification.
- Claims may be unverified or disputed. Verification must be an explicit authorized judgment on specific evidence, never inferred by counting rows. Rights approval is independent and never inferred from verification. No public publication in this slice.
- For general metadata provenance, a citation must attach to a particular field AND asserted value (including partial date precision), not just an entity. Preserve conflicting values as separate assertions; never overwrite core metadata from incoming evidence. The initial proposal includes typed field assertions for selected existing scalar core fields only; no generic JSON mutation engine, no arbitrary model names or dynamic SQL. Evidence of aliases, billing, tracklist, relationship assertions, identifier registries and future entities remains a subsequent scoped extension; not silently treated as verified.

## Proposed ERD

```mermaid
erDiagram
    ARTISTS ||--o{ CREDITS : contributes
    CREDIT_ROLES ||--o{ CREDITS : classifies
    RECORDINGS o|--o{ CREDITS : targets
    RELEASES o|--o{ CREDITS : targets
    ARTISTS o|--o{ METADATA_CLAIMS : targets
    RELEASES o|--o{ METADATA_CLAIMS : targets
    RECORDINGS o|--o{ METADATA_CLAIMS : targets
    CREDITS o|--o{ EVIDENCE : cites
    METADATA_CLAIMS o|--o{ EVIDENCE : cites
    SOURCES ||--o{ EVIDENCE : supplies
    SOURCES ||--o{ SOURCE_RIGHTS : governed_by
```

Each credit has exactly one recording or release. Each metadata claim has exactly one artist/release/recording. Each evidence row belongs to exactly one credit or metadata claim and one source. Source rights decisions apply only to their recorded scope; a source may have none. Explicit nullable FK columns with XOR CHECK constraints preserve referential integrity instead of unconstrained polymorphic type/id columns.

## Candidate physical schema (six new tables)

Conventional bigint IDs; timestamps; FK types compatible with existing core; restrict deletion of referenced records. All fields listed below are proposed, not executable DDL.

| Table | Candidate columns |
| --- | --- |
| credit_roles | id PK; code varchar(64) unique; label varchar(255); timestamps |
| credits | id PK; artist_id FK NOT NULL; credit_role_id FK NOT NULL; recording_id FK NULL; release_id FK NULL; timestamps |
| metadata_claims | id PK; artist_id FK NULL; release_id FK NULL; recording_id FK NULL; field varchar(64); asserted_value jsonb NOT NULL; timestamps |
| sources | id PK; title varchar(255); kind varchar(32) NULL; publisher varchar(255) NULL; reference_uri text NULL; reference_date date NULL; timestamps |
| evidence | id PK; source_id FK NOT NULL; credit_id FK NULL; metadata_claim_id FK NULL; locator varchar(512) NOT NULL; stance varchar(16) NOT NULL; observed_on date NULL; credited_as varchar(255) NULL; role_as_written varchar(255) NULL; timestamps |
| source_rights | id PK; source_id FK NOT NULL; use_scope varchar(32); decision varchar(16); decision_reference text NOT NULL; decided_at timestamp; valid_until timestamp NULL; timestamps |

### Constraints and relation details

- Credits XOR recording/release; partial unique indexes (artist_id,credit_role_id,recording_id) WHERE recording_id IS NOT NULL and equivalent release index. Reverse indexes on target IDs and role. Role code lower-case ASCII stable (e.g. producer, vocalist, composer, engineer); labels nonblank; no role auto-creation from unreviewed imports; no production seed authorized.
- Metadata claim XOR target; allowlist fields by target: artist display_name/kind; release title/release_type/release_date; recording title/duration_ms. JSONB is only typed asserted value, not model data or executable instructions. Nonblank JSON strings for text, JSON positive integer within int32 for duration, structured date object with year and optional month/day matching core calendar precision rules; SQL NULL is not a claim, JSON null not a supported value. Missing metadata means no assertion. Validate shape and calendar in DB where practical, with application validation before mutation. Distinct conflicting assertions are preserved. Unique claim per target/field/canonical JSON value via partial indexes; bound value sizes (e.g. string <=255 characters) so indexes stay safe. No generic writeback.
- Evidence XOR credit/metadata claim; nonblank locator (page, line, session entry, or timestamp as appropriate). A URI alone is insufficient when an exact locator is available. Stance allowlist supports/disputes/mentions. Unique per source+claim+locator+stance via partial unique indexes or bounded locator hash with collision-safe validation; proposal selects bounded locator varchar(512) for exact indexes. Do not store copyrighted excerpts or private documents in repository or public payloads. Optional credited_as/role_as_written are credit-only, and may be stored only within approved rights. No automatic fetch of reference_uri, no SSRF surface. Reference URI is optional, must be validated before any future use; local/physical references allowed.
- Source title nonblank; source kind candidate booklet/session_sheet/official_page/other or NULL; no authority inference or default trusted source; same title/URL not sufficient for deduplication. Optional reference_date is source's documented full date, not a guessed publication date. Evidence observed_on independent.
- Rights use_scope candidate reference_metadata/factual_extraction/quotation/artwork (artwork later); decision candidate allowed/denied; absence, expired decision, ambiguous reference, conflict or unknown means not approved. Source-level decisions only cover explicitly documented source and scope, not ownership of recordings or compositions. Append-only decision history is proposed; do not add a generic permission flag, default allowed, or automate approval. Store nonsecret decision reference, no legal documents/credentials. Future approval workflow must define actor, authority, revocation and overlapping decisions before real ingestion. Synthetic decisions can exercise separation only.
- Verification state is deliberately not a mutable flag in this schema. In this slice derived evidence summary: no support = unverified; any dispute = disputed (even if support exists); support present without dispute = supported, not verified. A later authorized review record tied to exact evidence revision is required for verified status; no public eligibility implied. Do not label a supported claim verified. Evidence mutation/revision and review lifecycle are deferred to next approval.
- Index referencing FKs not already covered by leading unique/index columns (including evidence by source and claim, rights by source/scope/date). Use Eloquent belongsTo/hasMany and scoped queries; no new graph DB, package, CMS or repository abstraction. Exact model naming Evidence (table evidence) explicit as needed. No public routes.

## Synthetic acceptance (not executed)

- PROV-01 / BR-02: A3 producer on T1 (C1); same contributor also engineer on T1 allowed; duplicate producer claim rejected. Same role on R1 allowed, no inheritance to T1/T2. Both reciprocal queries refer to same credit ID. Billed A1 not automatically a vocalist.
- PROV-02 / AT-02: S1 entry 01 supports C1; S1 entry 02 mentions C2; C2 remains unverified. S2 disputes C1, summary disputed. No row count or source label produces verified. Multiple sources may support one claim; identical citation duplicate rejected.
- PROV-03 / BR-03: two distinct release_date claims for R1 (year-only and conflicting exact date). Preserve both; evidence attached to exact asserted value; no overwrite of release date. Reject wrong field for target, malformed date and invalid value shape. E2 fixture now representable with two assertions.
- PROV-04: invalid contributor, role, source or target FK, zero/two targets, zero/two evidence targets, blank locator, invalid stance rejected. Referenced deletion restricted. No orphan evidence.
- PROV-05 / BR-07: synthetic rights decision for reference_metadata does not authorize factual_extraction/quotation/artwork. Denied/expired/unknown/conflicting decision not approval; support is independent of rights. No actual source approved, no network calls or real data.
- PROV-06 / BR-06: no public credit/source routes, no inferred publication, no source fetching or raw excerpts; test factories only and empty catalog/source tables before fixtures. Later authorization and review remain separate.

## Approved implementation boundary

Owner approved the six-table schema and PROV-01–06. Implemented database constraints and Eloquent relationships; executable tests in MusicProvenanceTest.php, verification pending CI. Conservative recorded-allowance summary returns true only for a single applicable unexpired allowed record, never authorizes actual use. No rights workflow or mutation endpoint. Rights workflow, actor/audit/revocation semantics, verification decisions, publication/authorization, public projection, corrections, Work/Track credits and source ingestion are subsequent scopes. No real source rights granted by this document.
