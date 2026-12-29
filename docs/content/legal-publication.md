# LEGAL-PUBLICATION — specification and owner decision package

Status: architecture approved; implementation preparation authorized in [Issue #26](https://github.com/fusumivietnam/muzik-os/issues/26). Not legal advice, approved notice text, source-rights permission or publication authorization.

## Outcome and boundaries

Deliver accessible, truthful legal information for the Music Website without introducing public registration, analytics, embeds, hosted audio, new dependencies, providers or real data. Preserve Starter Native. Existing [business rules](business-rules.md) BR-03/05/06/07, [publication authorization](publication-authorization-schema.md), and [publication acceptance checklist](../engineering/verification.md) remain authoritative. Acceptance and tasks live in Issue #26.

## Approved public interface (LEG-01/02)

| Route (GET/HEAD) | Purpose | Content requiring approval |
| --- | --- | --- |
| /privacy | Privacy notice | Operator, purposes, categories, recipients, retention, rights, contact and applicable jurisdiction |
| /terms | Terms of use | Service scope, acceptable use, attribution, external links, limitations and applicable terms |
| /rights | Rights and takedown information | Attribution, correction distinction, rights contact and review procedure |

Use static versioned content in the existing React/Inertia application rather than a CMS, database or public submission form. Prefer existing public layout and typography, semantic main/heading/navigation, visible keyboard focus, long-text wrapping, responsive layout and existing appearance mode. Approved compact footer links Privacy, Terms, Rights on public discovery pages; display only links to complete approved notices. No placeholder legal statements or invented contact details in public routes. No changes to accepted baselines without human acceptance. Alternative: one combined legal page reduces navigation but mixes different user intents; owner selected separate pages.

Route names approved; content language remains to be confirmed. Public read-only pages must not expose account, reviewer or private source data, accept arbitrary HTML or perform outbound fetches. No legal-request intake or data mutation. External contacts only after approval. Unknown routes continue to return 404.

## Implementation contract

The version-controlled `config/legal.php` contains an empty notices map until approved copy is supplied in a reviewed change. `LegalNotices` accepts only the three known keys, strict boolean approval and nonempty title, version, effective-date string and a nonempty list of plain-text paragraphs. It exposes only these four content fields and derives footer links from the same gate. Missing, incomplete or unapproved records return 404. No environment switch or request parameter enables notices. Date semantics and approved actual copy remain owner-review requirements.

The existing CI workflow runs default-hidden regression first, then positive browser tests with explicitly synthetic notices in the disposable testing checkout only, guarded by CI/test database checks and restored on exit. No test content is present in the committed legal config. Existing visual baselines are not updated; positive tests are interaction/layout checks, not human UI acceptance.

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

- D1: three-route architecture, static versioned content and compact Starter Native footer approved by owner. Public language(s) and actual notice versions remain to be confirmed.
- D2: supply approved publishable operator identity, legal/rights contact, applicable jurisdiction and approved privacy/terms/rights text (or authorize separate legal review). Do not put private documents or personal contacts in public GitHub.
- D3: approve data inventory, purposes, recipients, retention periods, erasure/access request procedure and handling of immutable history and backups based on actual operations.
- D4: confirm source-specific rights approvals separately; no real source is approved by this spec.
- D5: operational gates remain separate: production configuration, workload/recovery and human accessibility review. No deploy or preview authorization.

## Plan and verification (LEG-05)

Exact-main CI #219 passed and D1 is approved. Implement the fail-closed framework before D2: routes, allowlisted server props, conditional navigation and static notice renderer. D2 gates the addition of actual approved copy. Test guest routes, private-field exclusion and 404 behavior; exercise keyboard/landmark/long-text responsiveness at 320/390/1440 px using isolated synthetic content. Check public intake remains disabled and registration absent. Preserve strict accepted visual regression; if footer materially changes accepted visuals, obtain explicit human acceptance before baseline change, never reset to hide regressions. Full CI at exact PR head and human review required. Rollback via ordinary reviewed revert; no data migration or destructive rollback.

## Analyze

The pre-feature main has no dedicated legal routes; existing settings deletion is not a complete privacy erasure procedure. Actual operator, jurisdiction, approved notices, retention and processors unknown. No legal compliance conclusion. D1 authorizes the legal framework; D2 and D3 still gate publication. Public legal copy is not an implementation default.
