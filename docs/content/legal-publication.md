# LEGAL-PUBLICATION — specification and owner decision package

Status: proposed for owner review; preparation authorized in [Issue #26](https://github.com/fusumivietnam/muzik-os/issues/26). Not legal advice, approved notice text, source-rights permission or publication authorization.

## Outcome and boundaries

Deliver accessible, truthful legal information for the Music Website without introducing public registration, analytics, embeds, hosted audio, new dependencies, providers or real data. Preserve Starter Native. Existing [business rules](business-rules.md) BR-03/05/06/07, [publication authorization](publication-authorization-schema.md), and [publication acceptance checklist](../engineering/verification.md) remain authoritative. Acceptance and tasks live in Issue #26.

## Proposed public interface (LEG-01/02)

| Route (candidate GET/HEAD) | Purpose | Content requiring approval |
| --- | --- | --- |
| /privacy | Privacy notice | Operator, purposes, categories, recipients, retention, rights, contact and applicable jurisdiction |
| /terms | Terms of use | Service scope, acceptable use, attribution, external links, limitations and applicable terms |
| /rights | Rights and takedown information | Attribution, correction distinction, rights contact and review procedure |

Use static versioned content in the existing React/Inertia application rather than a CMS, database or public submission form. Prefer existing public layout and typography, semantic main/heading/navigation, visible keyboard focus, long-text wrapping, responsive layout and existing appearance mode. Proposed compact footer links Privacy, Terms, Rights on all public discovery pages; inspect actual layout and obtain concept approval before editing. No placeholder legal statements or invented contact details in public routes. No changes to accepted baselines without human acceptance. Alternative: one combined legal page reduces navigation but mixes different user intents; separate pages are proposed, not approved.

Route names and content language to be confirmed. Public read-only pages must not expose account, reviewer or private source data, accept arbitrary HTML or perform outbound fetches. No legal-request intake or data mutation. External contacts only after approval. Unknown routes continue to return 404.

## Personal-data decision inventory (LEG-03)

| Surface | Existing evidence or verification needed | Owner decision / gate |
| --- | --- | --- |
| Internal accounts | Fortify registration disabled; authenticated settings/profile deletion exists and calls user deletion | Account provisioning, authorized roles, identity/contact retention and audit references; verify FK behavior before any erasure change |
| Sessions | config/session.php defaults to database, idle lifetime 120 minutes, encryption setting false; actual production configuration unknown | Session lifetime, encryption, cookie/TLS/proxy settings, session cleanup; verify deployed configuration separately |
| Corrections | CorrectionIntake middleware requires testing and synthetic flag or bounded CI conditions; production disabled | Whether to enable later; minimization, purposes, access, retention and response process before enablement |
| Catalog history and evidence | Existing immutable history and source-rights contracts | Distinguish factual/public catalog metadata from personal/private evidence; reconcile erasure, audit attribution and rights revocation without destructive shortcuts |
| Logs/cache/hosting/email | Actual production collection, recipients and retention not established | Inventory actual configuration, processors, access, log redaction and retention before notices |
| Backup | Existing synthetic logical restore smoke verifies six table counts; no production evidence | Backup access/encryption/expiry, restore and erasure replay process, measured RPO/RTO in separately approved environment |

Do not infer retention periods from session lifetime or promise unconditional deletion. A request procedure must identify intake channel, identity verification proportionate to risk, authorized reviewer, decision and response, restricted record of action, backup expiry and restoration handling. No destructive operations or new schema approved. Assess whether existing account deletion conflicts with immutable foreign keys using synthetic tests only after implementation gate opens.

## Rights and publication (LEG-04)

Public availability is not reuse permission. Use existing source-rights lifecycle and claim-specific evidence. Before real ingestion, record source owner, authorized fields/assets, permitted use, attribution, expiry/revocation and approval reference in the existing canonical process; keep restricted material out of the public repository. Rights requests are distinct from catalog correction proposals. Proposed handling: verify claim and scope, restrict affected public exposure through authorized existing lifecycle where appropriate, record decision, communicate outcome through approved channel; no automatic deletion or new workflow authorized.

## Owner decision package

- D1: approve proposed three-route architecture and compact Starter Native footer concept; confirm public language(s), route naming and notice versioning.
- D2: supply approved publishable operator identity, legal/rights contact, applicable jurisdiction and approved privacy/terms/rights text (or authorize separate legal review). Do not put private documents or personal contacts in public GitHub.
- D3: approve data inventory, purposes, recipients, retention periods, erasure/access request procedure and handling of immutable history and backups based on actual operations.
- D4: confirm source-specific rights approvals separately; no real source is approved by this spec.
- D5: operational gates remain separate: production configuration, workload/recovery and human accessibility review. No deploy or preview authorization.

## Plan and verification (LEG-05)

After exact-main CI is verified and D1/D2 approved: inspect public layout and route/controller conventions; implement minimal static pages, navigation and approved copy, no schema migration; use existing components; add targeted route/guest/no-private-props/404 tests and keyboard/landmark/long-text responsive tests at 320/390/1440 px in existing browser suites. Check public intake remains disabled and registration absent. Preserve strict accepted visual regression; if footer materially changes accepted visuals, obtain explicit human acceptance before baseline change, never reset to hide regressions. Full CI at exact PR head and human review required. Rollback via ordinary reviewed revert; no data migration or destructive rollback.

## Analyze

Main has no dedicated legal routes; existing settings deletion is not a complete privacy erasure procedure. Actual operator, jurisdiction, approved notices, retention and processors unknown. No legal compliance conclusion. Preparation can proceed while main CI review is deferred by owner; application changes remain gated. Public legal copy and material UI approval are blocking decisions, not implementation defaults.
