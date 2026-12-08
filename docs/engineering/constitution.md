# Delivery constitution

Owner-approved direction: Spec Kit-aligned GitHub-native engineering (Issue #13). This constitution was integrated through PR #14; subsequent changes require the same approved delivery process. [AGENTS.md](../../AGENTS.md) governs operating authority; [verification protocol](verification.md) governs executable evidence.

## Principles

1. **Best fit over latest.** Choose supported, secure, compatible upstream components that meet the product's needs and resource constraints. Pin resolved dependencies; evaluate upgrade benefit, compatibility, risk and rollback. Do not upgrade merely because a newer version exists.
2. **Upstream-first and sufficient.** Reuse, configure, extend, then create only when necessary. Prefer Laravel-native and accepted Starter Native patterns. Avoid speculative abstractions and dependencies.
3. **Evidence over assumption.** Trace approved requirements to executable acceptance and exact-SHA evidence. Performance work needs a reproducible bottleneck or unmet capacity target; stop when the agreed acceptance threshold is met. Preserve correctness, authorization and provenance over speed.
4. **Explicit product authority.** Existing approved domain rules govern semantics. No public registration, hosted audio, real ingestion, rights grants or deployment by implication. Verification recency never overrides validity, revocation, rights or publication eligibility.
5. **One source of truth.** Canonical repository Markdown records durable decisions; Issues/Milestones own delivery acceptance; Projects are views and native automation. Do not maintain a second status database.
6. **Proportionate delivery.** One approved issue, one branch, one integrated PR and deterministic CI. Small fixes need concise issue acceptance, not ceremonial documents. Human acceptance and operational gates remain distinct from CI success.
7. **Safe change and recovery.** Preserve accepted visual baselines and fail-closed contracts; require explicit owner approval for material scope, architecture, merge, preview or deployment. Record recovery and rollback for consequential changes.

Use the [workflow](specification-workflow.md) to apply these principles. Conflicts with existing approved requirements must be surfaced to the owner, not silently resolved by changing semantics.
