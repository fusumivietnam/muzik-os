# Project Skills

Repository-native, manually discovered guidance for ChatGPT Web/GitHub delivery. No automatic loading, CLI, agents or external service is implied. Read only the skill relevant to the current task; canonical rules remain in AGENTS.md, constitution and verification protocol.

- [GitHub-native delivery and recovery](../../.agents/skills/github-workflow/SKILL.md)
- [Specification-driven delivery](../../.agents/skills/spec-driven/SKILL.md)
- [Laravel-native implementation](../../.agents/skills/laravel-engineering/SKILL.md)
- [Evidence-first quality assurance](../../.agents/skills/quality-assurance/SKILL.md)

## Engineering preflight

Before implementation and delivery, apply the canonical [Engineering preflight](verification.md#engineering-preflight) and [quality assurance skill](../../.agents/skills/quality-assurance/SKILL.md). Prepare coherent changes against exact HEAD, prefer atomic commits with verified tree and guarded branch update, run locked deterministic checks only where authorized runtime exists, and use the existing fast-fail CI and diagnostic recovery otherwise. Do not treat source review as execution or add another toolchain. Record repeated failure prevention in the relevant existing skill/protocol rather than a separate registry.

## ENG-STANDARD gap analysis (pre-change baseline)

| Area | Existing / gap | Resolution |
| --- | --- | --- |
| Authority and Spec Kit alignment | Existing | Reuse constitution, workflow and specification index |
| Project Skills | Missing | Four concise manually discoverable skills |
| Context and handoff | Partial | Issue/PR exact-SHA evidence, no duplicate status store |
| Decisions | Partial | Canonical decision-record and handoff convention in [specification workflow](specification-workflow.md); no parallel registry |
| Documentation | Partial | Reconcile stale README and constitution status |
| CI concurrency and locked downloads | Existing | Retain |
| Static checks and duplicate tests | Partial | Early formatting gates; generated-code-dependent checks after build; full suite once |
| Change filtering and manual recovery | Missing | Conservative draft Markdown-only filtering; full ready/main/manual |
| Browser caching | Missing | Locked Chromium cache experiment; measure before retaining |
| Runtime verification | Partial | Exact-head full regression and post-merge main evidence required; see Issue/PR for live evidence |

No application, database, permissions, dependencies or publication change is authorized by this standard.
