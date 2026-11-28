# R1 Core Music Catalog — schema proposal

Status: **Approved for implementation** by owner, issue #3 / PR #4. Scope: migrations, models, relationships, synthetic factories and CAT-01–06 tests only. No public routes, real ingestion, default catalog seeding, new dependencies, merge or deployment. References MUS-01–03, BR-01/03/06/07, candidate BR-08/09/10 and AT-01/05. Existing business rules take precedence; this document proposes refinements for owner approval.

## Identity and scope

- Artist is an independently identified person, group or other credited artist entity. Same name is not identity. Type may be unknown; no group-membership graph in this slice.
- Release is a particular issued edition, not the abstract album family. Different documented editions have distinct IDs. Do not infer edition equivalence from title, barcode or date. Edition grouping, label and territory modeling are deferred.
- Recording is a distinct recorded realization, independent of release placement. Multiple releases can reference it; distinct takes, remixes and live recordings are not merged by title. Do not infer sameness solely from duration, performer, ISRC or title. Work/composition and version relationship models deferred; no standalone Work module.
- Track is one ordered placement of a recording on a release medium. A displayed title can differ from the recording title. The same recording may appear more than once on one release; position, not recording ID, defines placement.
- Artist attribution on releases and recordings records ordered primary/billed artists, not contributor roles. Credit/evidence modules must later support precise contributor-role assertions without duplicating billed attribution as a verified credit.
- No standalone release-group, medium, label, genre, external-ID registry, work, version graph or search service in the initial core. Medium number is sufficient for multi-disc ordering; a separate medium entity is deferred.

## Proposed ERD

```mermaid
erDiagram
    ARTISTS ||--o{ ARTIST_ALIASES : has
    ARTISTS ||--o{ ARTIST_RELEASE : billed_on
    RELEASES ||--o{ ARTIST_RELEASE : bills
    ARTISTS ||--o{ ARTIST_RECORDING : performs_on
    RECORDINGS ||--o{ ARTIST_RECORDING : bills
    RELEASES ||--o{ TRACKS : contains
    RECORDINGS ||--o{ TRACKS : appears_as
```

Each association row has exactly one referenced entity on each side. Draft artist/release/recording may have zero associations. Publication eligibility requires subsequent explicit rules; no minimum association count is imposed on draft records.

## Candidate physical schema (PostgreSQL 18 / Eloquent)

Use Laravel conventional table names, bigint identity primary keys, foreignId-compatible bigint references, timestamps with UTC application convention, and database constraints plus Form Requests/domain validation. IDs are stable and never recycled or derived from names. Numeric public route identity is proposed; slugs/canonical SEO strategy deferred. No polymorphic relation needed for this core.

| Table | Proposed fields (not final migration) |
| --- | --- |
| artists | id PK; display_name varchar(255) NOT NULL; kind varchar(32) NULL; created_at, updated_at |
| artist_aliases | id PK; artist_id FK NOT NULL; name varchar(255) NOT NULL; created_at, updated_at; UNIQUE(artist_id,name) |
| releases | id PK; title varchar(255) NOT NULL; release_type varchar(32) NULL; release_year smallint NULL; release_month smallint NULL; release_day smallint NULL; created_at, updated_at |
| recordings | id PK; title varchar(255) NOT NULL; duration_ms integer NULL; created_at, updated_at |
| tracks | id PK; release_id FK NOT NULL; recording_id FK NOT NULL; medium_no integer NOT NULL default 1; position integer NOT NULL; display_title varchar(255) NULL; created_at, updated_at; UNIQUE(release_id,medium_no,position) |
| artist_release | artist_id FK; release_id FK; position integer NOT NULL; composite PK(artist_id,release_id); UNIQUE(release_id,position); timestamps |
| artist_recording | artist_id FK; recording_id FK; position integer NOT NULL; composite PK(artist_id,recording_id); UNIQUE(recording_id,position); timestamps |

Aliases support MUS-01, not automatic identity merging. Artist kind candidate person/group/other; release_type candidate album/single/ep/other. Unknown = NULL, not fabricated unknown text. Exact vocabularies are intentionally not enforced as enums in this slice; nullable varchar fields preserve future review. Do not add ISRC/UPC constraints until identifier/provenance rules are approved. No public URLs, artwork, audio or source copying in this slice.

### Integrity and indexes

- Nonblank display names/titles/aliases (trim validation, database check where practical); preserve Unicode spelling and case; no global unique name/title. Exact same alias per artist rejected; identical names across artists allowed. No destructive normalization.
- All references nonnull and validated by FK. Restrict deletion of referenced entities; no cascade or delete feature approved. No soft-delete policy decided.
- Track medium/position and billing position are positive integers; duration NULL or positive integer. No contiguous-position DB requirement; preserve documented gaps. Sort by medium_no, position; artist order by position. Do not infer missing track positions.
- Release date parts preserve precision: all NULL, year only, year+month, or year+month+day; year 1–9999, month 1–12, valid Gregorian day. Check hierarchy/ranges in DB; calendar validity in app and preferably DB after implementation review. No invented Jan 1. Conflicting assertions deferred to evidence model; do not choose a disputed date as fact.
- Unique track position per release/medium; no unique(release_id,recording_id). Distinct release editions with same title allowed.
- Composite PK prevents duplicate billed artist on same target. Reordering uses transaction and safe temporary positions or equivalent; no partial mutation. No unique title/name/ISRC identity shortcut.
- PostgreSQL does not automatically index referencing FKs: add reverse index tracks(recording_id), artist_release(release_id,position) and artist_recording(recording_id,position) via existing unique constraints; artist_id leading composite PKs and alias uniqueness cover artist-side traversal. Track release-side traversal covered by unique constraint. Avoid redundant indexes. Search indexes deferred until actual query/normalization review.
- Eloquent: Artist hasMany aliases, belongsToMany releases/recordings withPivot(position) and withTimestamps; Release hasMany tracks ordered by medium/position, belongsToMany artists; Recording hasMany tracks, belongsToMany artists; Track belongsTo release/recording. Composite pivot keys used via belongsToMany, not ordinary Eloquent models with composite primary keys. No custom ORM or generic repository abstraction.

## Publication, provenance and rights boundary

All initial synthetic core rows are internal/unpublished. Do not introduce public catalog routes, default public status, automatic publication, arbitrary provider links or real ingestion in this slice. Publication/verification/rights are separate dimensions, not one enum. Before any public catalog exposure, approve the lifecycle/authorization and claim-level evidence/rights schema; enforce eligibility for entity and all linked projections. No private reviewer/submitter data in public responses. Unverified or missing evidence is not proof. This proposal deliberately does not design a status field that pretends to implement the later workflow. No default seed of real users/catalog. Fixture records are test-only.

## Acceptance proposal

- CAT-01 / AT-01: one recording appears on two releases and both reverse views resolve identical ID. Same recording at two distinct positions on one release allowed; duplicate position rejected.
- CAT-02 / BR-01: A1 and A4 with identical display names remain independent; T1/T2 with same title remain distinct. Same alias across artists allowed, duplicate alias within artist rejected.
- CAT-03 / BR-01: multiple billed artists with deterministic order; duplicate artist/position rejected; invalid FK rejected; no contributor-role inference.
- CAT-04 / BR-03: unknown date/duration stored NULL; year/month precision preserved; invalid calendar dates, partial hierarchy and negative positions/duration rejected.
- CAT-05 / BR-06/07: no public catalog exposure or real-data insertion, no automatic merge or deletion; referenced deletion restricted. Tests use isolated PostgreSQL with synthetic factories.
- CAT-06: transaction rollback on invalid tracklist or billing reorder; no partial state. Test DB constraints as well as application validation; use Laravel RefreshDatabase on disposable PostgreSQL and targeted tests then composer ci:check.

Executable CAT-01–06 tests are implemented in tests/Feature/Catalog/CoreCatalogTest.php; CI evidence must be recorded separately. Database constraints enforce calendar validity and write integrity. No HTTP write endpoints or Form Requests yet; application validation and authorized reorder operations belong to a later approved mutation slice.

## Owner decision — approved core scope

Approve or amend: numeric stable IDs and edition-level Release; aliases; ordered billed artist pivots; track medium/position; nullable date parts/duration; restricted deletes; internal-only core; no public routes or evidence/credit schema until next approved slice. If a public vertical slice is desired immediately, first approve publication and provenance rules rather than bypass them. Schema approval is distinct from scope to implement, merge or deploy.
