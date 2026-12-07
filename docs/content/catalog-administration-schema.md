# Catalog Administration & Relationship Provenance

Status: schema and Starter Native Admin UI concept approved for implementation by owner on 2026-11-29 (Issue #11). Implementation in draft PR #12; acceptance is separate. Depends on merged #10 and main CI success. MUS-01–05/08/10; BR-01/02/03/05/06/07; AT-01/02/04/05/10. No actual role grants, source-rights grants, real data, public routes, preview or deployment authorized here.

## Outcome and boundaries

Internal operators can create stable Artist, Release and Recording identities, prepare scalar metadata, aliases, ordered billing and track placements, attach exact evidence and prepare immutable eligible publication revisions. Separate working catalog from verified assertions and public snapshots. Existing 17 music-domain tables and authentication remain authoritative. Do not introduce Work, release groups, external identifiers, automated deduplication, import, provider links, corrections intake or a generic CRUD engine.

## Authorized commands

All catalog screens require auth, verified email and catalog.view. Editor/Owner can create/edit working entities, aliases, billing and tracklist; propose assertions and record evidence from separately approved sources. Reviewer/Owner decide exact claim verification and entity review. Publisher/Owner publish or withdraw. Owner alone records explicitly approved rights. No role management UI. Role must be rechecked inside transaction on fresh locked actor; UI capabilities are hints, never authority. Use existing CatalogPolicy/Gates and PublicationService. Do not broaden dashboard/settings permissions inadvertently.

- Create entities with nonblank name/title, optional known typed values only; scalar updates do not write metadata claims automatically. Explicitly create typed assertion, select existing conflicting assertion or add evidence. Unknown remains NULL. Never merge by normalized name.
- Draft working edits are distinct from immutable catalog_revisions (which require accepted eligible claims). No editing/deleting published snapshots. Direct changes to working rows do not expose data; evidence or rights changes invalidate affected eligibility. No delete endpoints, no destructive sync/detach, no cascade, no automatic identity merging.
- Alias addition preserves spelling. Rename via add a new alias and explicit selection in later revision, not overwrite an attested alias. Existing alias row remains available internally. Billing additions and position changes retain artist/target identity. Track placement remains stable id; changes to position/title/recording are explicit working edits, not new recorded realization. Relationship omission from a later revision is explicit, not deletion of historical facts.
- Order commands take complete ordered working set and expected version, reject unknown/duplicate/missing IDs, positive positions, preserve documented gaps, reject cross-target rows. Use deferrable unique constraints or safe temporary positions within transaction (proposal selects temporary positive positions with overflow guard). No implicit creation of referenced artists/recordings.
- Evidence additions reference exactly one claim and source with locator/stance. Existing evidence/source content edits deferred; new evidence can dispute or correct. Never copy raw excerpts or fetch URLs. Real source ingestion remains separate approval; fixtures only.
- Duplicate candidates are nonblocking internal warnings, never automatic merge. No bulk imports or deletion.

## Schema proposal — two new tables and narrow extensions

Candidate names/types only. Bigint IDs, restricted FKs, UTC times. Preserve the existing typed scalar metadata_claims and credits. Relationship assertions use a separate typed table; no unconstrained polymorphic IDs or arbitrary JSON patch.

| Table | Proposed columns |
| --- | --- |
| relationship_claims | id PK; kind varchar(24) NOT NULL; artist_alias_id FK NULL; billed_artist_id FK NULL; release_id FK NULL; recording_id FK NULL; track_id FK NULL; asserted_alias varchar(255) NULL; asserted_position integer NULL; asserted_medium_no integer NULL; asserted_recording_id FK NULL; asserted_display_title varchar(255) NULL; timestamps |
| catalog_mutation_events | id PK; artist_id/release_id/recording_id nullable FKs XOR; sequence positive bigint; actor_id FK users; action varchar(32); reason text; before_snapshot jsonb; after_snapshot jsonb; occurred_at timestamp; UNIQUE(target, sequence) via partial indexes |

Extensions: evidence.relationship_claim_id nullable FK and claim_verifications.relationship_claim_id nullable FK; existing XOR checks become three-way exactly-one. Existing credit/metadata rows remain valid. No data backfill, no synthetic production seed. Existing catalog_revision_verifications manifest can reference the expanded verification target without new join table. Relationship claims immutable (no update/delete); mutation events append-only. Existing snapshots v1 remain interpretable; new relationship-aware revisions schema v2. Do not alter historic payload or digest. Retain v1 eligibility semantics; v1 never represents a verified tracklist/billing/aliases. Future public release page must require complete v2 explicitly reviewed relationship projection, not infer completeness from v1.

### Exact target shapes

| kind | Required fields | Meaning |
| --- | --- | --- |
| alias | artist_alias_id, asserted_alias | Alias row belongs to its artist; exact original spelling assertion. |
| release_billing | billed_artist_id, release_id, asserted_position | Artist credited as billed at a specific ordered position on release. |
| recording_billing | billed_artist_id, recording_id, asserted_position | Artist billed at a specific ordered position on recording. |
| track_placement | track_id, release_id, asserted_recording_id, asserted_medium_no, asserted_position; optional asserted_display_title | Exact release placement, not a Recording identity assertion. |

All other columns NULL for each shape. Nonblank alias/display title, positive numeric values. FKs for billing composite pair to existing artist_release/artist_recording if feasible with nullable column shape and MATCH SIMPLE; no detaching existing rows. Track release ownership validated against track row (composite FK track_id/release_id via unique id/release_id or immutable identity guard); alias owner and track release owner cannot be reassigned by services. Database checks enforce shape; service checks ownership and typed bounds. Partial unique indexes by kind and target + asserted values; use PostgreSQL NULLS NOT DISTINCT for nullable display title uniqueness. Conflicting assertions retained; uniqueness does not collapse differing values. Evidence target-specific partial unique index by source/relationship_claim/locator/stance. Verification target/decided_at index. Reverse indexes on references. No row count implies truth. Asserted relationship value is independent of current working row; verification snapshots bind exact asserted values, relevant stable IDs, evidence set and rights, not mutable order or title from working state.

```mermaid
erDiagram
    ARTIST_ALIASES o|--o{ RELATIONSHIP_CLAIMS : asserted
    ARTISTS o|--o{ RELATIONSHIP_CLAIMS : billed
    RELEASES o|--o{ RELATIONSHIP_CLAIMS : target
    RECORDINGS o|--o{ RELATIONSHIP_CLAIMS : target_or_asserted
    TRACKS o|--o{ RELATIONSHIP_CLAIMS : placement
    RELATIONSHIP_CLAIMS o|--o{ EVIDENCE : cited
    RELATIONSHIP_CLAIMS o|--o{ CLAIM_VERIFICATIONS : reviewed
    USERS ||--o{ CATALOG_MUTATION_EVENTS : acts
    ARTISTS o|--o{ CATALOG_MUTATION_EVENTS : target
    RELEASES o|--o{ CATALOG_MUTATION_EVENTS : target
    RECORDINGS o|--o{ CATALOG_MUTATION_EVENTS : target
```

### Mutation history and stale writes

One event per affected working entity per command (including before/after typed scalar/relationship snapshot, actor and reason). No secrets, raw source documents or arbitrary request payload. Bound event size (64 KiB per snapshot), reason 1–4000 chars, known action allowlist, sequence starts at 1. Existing entity with no event has sequence 0. Internal create event sequence 1. Use latest mutation sequence as expected version; reject stale with HTTP 409 and show refresh/recompare; do not silently retry writes. For claim/evidence changes, lock and version the owning entity; evidence targeting a credit belongs to credited release/recording. Source rights remain existing explicit command; source creation separate owner-authorized source registration, no actual rights implied. Source creation may be covered by existing source metadata and explicit source registration audit in a later scope; in this slice only select existing synthetic sources, no source creation/edit endpoint. New relationship assertion/evidence changes record owning entity event. All commands use same PostgreSQL transaction advisory lock (721901,1) and fresh actor/target row locks; extract shared lock helper from PublicationService without changing semantics. Future actual parallel publication/mutation race test required before public routes. No schema-level global DB user permission changes.

## Verification and projection v2

Extend current verification service union to RelationshipClaim; exact immutable typed assertion and stable relationship ownership in snapshot, evidence/source metadata and live rights decisions in digest. Accepted only with support/no dispute; latest decision per claim; missing/expired/revoked/ambiguous rights fails closed. Never infer a credit from billing. New evidence invalidates exact affected verification. Working reorder/alias edit does not change previously verified assertion or publish new data. No implicit public omission or update.

V2 revision manifest explicitly selects verified scalar/credit and relationship claims. Build typed payload from verified claims only, no direct ORM serialization. Alias list for Artist, ordered billing for Release/Recording, ordered placements for Release, each with stable references. Require unique selected alias spelling per artist, unique billing artist and position per entity, unique track ID and medium/position per release; allow repeated Recording IDs at different positions. No claims from unrelated target. Mandatory name/title remains. For Release require nonempty explicitly reviewed tracklist and billing; for Recording nonempty explicitly reviewed billing; no guessing absent relationships. Reviewer acceptance of selected manifest means completeness relative to reviewed source, not a guarantee all real-world relationships known. Artist aliases optional. Preserve omitted optional values. Published linked Artist/Recording eligibility required. Avoid recursive cycle: Release depends on Recording and billed Artists; Recording depends on billed Artists and contributors; Artist no outward publication dependency. Reciprocal reverse views derived only from eligible snapshots, not live working tables. Any dependency invalidation hides affected projection. Public routes/search/SEO later. Citation projection proposal: allowlisted source title and locator only from supported selected evidence with live reference_metadata and factual_extraction rights; no raw URI, decision references, actor, notes or private data; no quote/artwork. Citation UI internal now; public citation exposure separate approval. V2 projection contract can be tested internally.

## Admin UI concept (Starter Native)

Use existing resources/js/layouts/app-layout.tsx (AppSidebarLayout) and resources/js/components/app-sidebar.tsx; keep sidebar inset/icon collapse, breadcrumbs, native theme, fonts, tokens, button/input/card/dialog primitives, Inertia forms and Wayfinder routes generated by existing build. Inspect actual available components before implementing, reuse first; no new package/design system. No separate React prototype or visual baseline. Existing dashboard remains Overview; contextual Catalog navigation (Artists, Releases, Recordings) and Sources & Rights / Review entries only when corresponding scoped screen exists; Settings unchanged. Do not show dead links or fake statistics. All screens require catalog.view, server-filtered capabilities (explicit booleans not raw role), no private data in shared global props.

- Catalog index: title + create button if allowed, search internal names/IDs (bounded query, pagination; no accent-ranking claim), entity type navigation, stable ID, working name/title, verification/publication status independently, last mutation sequence. Empty state and clear error. No misleading green verified badge on supported-only claims.
- Entity detail: breadcrumb Catalog / type / ID; header working name, separate Working / Verification / Publication indicators, eligible published snapshot read-only compare, contextual Overview / Relationships / Credits / Evidence / History (Listening deferred). Overview edit form uses named fields, nullable date precision, field errors, reason, expected sequence. No auto-save.
- Relationships: Artist alias table; Release/Recording ordered billing; Release tracklist grouped by medium. Explicit add/reorder actions, accessible up/down buttons and numeric position controls, never drag-only; search/select existing entity by stable ID with duplicate-name disambiguation; confirmation before saving; no delete/detach. Each relationship row shows exact assertion selection and evidence summary. Missing evidence explicit.
- Credits and Evidence: inspect existing credit/role and scalar/relationship assertions, source title/locator/stance, competing claims; create evidence only via allowed command; role vocabulary management and source creation deferred. Review queue/detail: select exact claim, show snapshot/current values, reason, accept/reject verification; entity manifest submit/accept/reject separate from publish/withdraw, stale/rights/dependency blocked state. Owner rights recording via existing service only if separately authorized; no real approvals. History lists actor, timestamp, reason and change summary with restricted access.
- Responsive: 1440/390/320 CSS px; native sidebar collapse/drawer, single-column forms on mobile, wrap long Vietnamese names, tables horizontally scroll with accessible labels or stacked rows, keyboard focus, logical tab order, semantic labels, no color-only statuses. Confirm publish/withdraw and handle 403/409/422 without leaking private data. Light/dark/system. No external links fetched. Human review on integrated implementation with synthetic fixtures; Playwright baseline only after acceptance.

### Focused Catalog Workspace refinement (owner approved)

Supersedes the earlier multi-section default editing presentation, not its business rules. Read-first index and detail, bounded content width, music names before stable IDs, contextual sheets for create/edit/relationships/evidence/review/history, collapsed revision manifest and digest. Keep verification and publication eligibility distinct. Ordering uses actual current position and keyboard-accessible up/down controls, preserving gaps, repeated recording placements, full-order confirmation, reason and optimistic sequence. Do not introduce an independent design system, schema, permissions or public route. Review actual integrated screens at the existing ADM-08 viewport/theme/keyboard/error matrix before acceptance.

## Acceptance criteria — ADM-01–08

- ADM-01: guest/unverified/unassigned denied all internal endpoints; editor can create/edit but cannot verify/publish/rights; reviewer/publisher read-only working catalog; owner explicit commands; profile tampering blocked; no public registration.
- ADM-02: create distinct same-name Artists, reuse Recording across Releases, partial dates preserved; invalid/unknown fields rejected; no automatic metadata claim, duplicate merge or deletion. All mutations audit actor/reason and typed before/after.
- ADM-03: aliases exact spelling, billing stable ordered pair, track placement stable ID and repeated recording allowed; atomic reorder with gaps; duplicate/foreign/overflow invalid commands roll back entirely; stale expected sequence 409.
- ADM-04: relationship shape/FK/XOR/uniqueness enforced; conflicting assertions preserved; evidence attaches exact assertion, cannot prove unrelated relationship/credit; no support implies verified.
- ADM-05: verification snapshot changes on evidence/source/rights change; stale/denied/expired/ambiguous rights and disputes block; v1 historic revisions unchanged; v2 only selected claims, mandatory billing/tracklist and eligible references, duplicate slots rejected; private fields omitted.
- ADM-06: working edits never overwrite eligible published snapshot; explicit replacement supersedes atomically; linked withdrawal hides dependent projection; reverse relationship view uses eligible snapshots; no public routes. Two-connection lock contention and competing stale mutations tested; full simultaneous command race before public exposure.
- ADM-07: internal index/detail/form/review capabilities tested via Inertia response/HTTP, pagination and validation, no dead navigation, no real source/role provisioning, no network calls, no default data seed.
- ADM-08: actual integrated Starter Native visual review desktop/mobile light/dark/system, keyboard order/focus, long names, empty/error/409 states, no new design tokens or independent prototype. Human acceptance required; automated tests not visual acceptance. No preview/deploy without approval.

## Approved decisions

Two new tables (19 total music-domain tables) and three-way evidence/verification XOR extension; append-only relationship assertions and mutation events; no destructive relationship deletion; existing source selection only; v2 manifest completeness and eligible dependency rules; shared transaction lock and sequence-based optimistic concurrency; internal Starter Native screen concept and ADM-01–08. Owner explicitly approved implementation of these decisions on 2026-11-29; human acceptance remains outstanding. No actual source-rights grant, account provisioning, public catalog, real data or deployment.
