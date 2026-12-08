# Specification workflow

A GitHub-native adaptation of Spec Kit concepts, not an installation of Spec Kit or a new toolchain. See [constitution](constitution.md), [operating rules](../../AGENTS.md), and [verification protocol](verification.md).

| Stage | Required output | Gate |
| --- | --- | --- |
| Spec | Outcome, boundaries, requirement/rule IDs, contracts, observable acceptance, unresolved decisions | Owner-approved scope and material decisions |
| Plan | Smallest sufficient implementation, impacted paths, alternatives, migration/rollback and risks when applicable | Approved design/architecture if changed |
| Tasks | Ordered issue checklist with tests and evidence links; stable feature ID for cross-document work | Ready under AGENTS.md |
| Analyze | Compare spec, plan, tasks, existing contracts and tests; identify gaps, contradictions and unapproved expansion | Resolve material gaps before edits |
| Converge | Implement on branch, targeted checks, integrated regression, exact-SHA evidence, review and reconcile only approved differences | Verified then human acceptance; explicit merge approval |

## Artifact ownership

Use the [Specification Index](../specification-index.md) to discover canonical specs. Extend existing specs in place when rules change; do not recreate them in a parallel directory. Plans may live in the issue or linked repository Markdown when durable architecture matters. Tasks and acceptance live in Issues, with Milestones for delivery grouping. PRs link the issue, feature and evidence. Projects should display the same issue records with native status automation; do not replicate acceptance checklists or introduce a management backend.

Suggested issue sections: Feature ID / outcome; canonical requirements; in/out scope; plan and risks; acceptance checklist; analyze findings; review evidence and open gates. Small fixes can use a short outcome, affected contract, acceptance test and PR link instead of separate spec/plan/tasks files.

## Decision records and handoff

For a material decision, record context, constraints, considered alternatives, selected option, owner approval reference, consequences, verification and rollback in the relevant canonical specification or existing decision record. Do not introduce a parallel ADR registry when the durable decision already has an authoritative home. Issue and PR comments provide approval and execution evidence, not duplicate normative requirements. Supersede obsolete decisions explicitly and link replacements. For a handoff, identify the live Issue/PR, current branch/head/base SHA, last verified run and unresolved gates; the next session revalidates live state before acting.

## Analyze and converge checklist

- Every material requirement has a test or explicit human/operational verification gate.
- No silent changes to permissions, data contracts, source rights, approved design or public behavior.
- Prefer existing locked tooling; record actual checks, exact SHA, failed checks and unexecuted checks.
- Compare alternatives against support, security, compatibility, cost, maintenance and measurable need; stop at sufficient acceptance.
- Keep proposed, approved, implemented, verified, accepted and deployed distinct. Merge is not publication or deployment.
- If a gate fails, diagnose before retrying; do not relax tests or regenerate accepted baselines to hide failure.

## Worked example

Feature CAT-ADM: [Catalog Administration & Relationship Provenance](../content/catalog-administration-schema.md). Existing ADM-01–08 remain authoritative. [Issue #11](https://github.com/fusumivietnam/muzik-os/issues/11) is the task/acceptance record; [PR #12](https://github.com/fusumivietnam/muzik-os/pull/12) contains implementation and convergence evidence. The owner accepted the integrated workspace; strict visual checks and backend regression passed at the approved HEAD. Operational survival/restore and concurrent workload characterization remain pre-publication gates, not implied by merge. No new product requirement is introduced by this example.

## Control Center

Use GitHub Projects as a view over Issues and PRs: Backlog, Ready, In progress, Review, Done and blocked visibility. Prefer built-in automation when supported; only mark Done after the applicable review gate. A project configuration is not considered implemented until inspected. Connector inability to inspect or configure Projects is a blocker to that operational step, not a reason to add a tool or create a second source of truth.
