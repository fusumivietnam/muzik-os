# Project Skills

Repository-native, manually discovered guidance for ChatGPT Web/GitHub delivery. No automatic loading, CLI, agents or external service is implied. Read only the skill relevant to the current task; canonical rules remain in AGENTS.md, constitution and verification protocol.

- [GitHub-native delivery and recovery](../../.agents/skills/github-workflow/SKILL.md)
- [Specification-driven delivery](../../.agents/skills/spec-driven/SKILL.md)
- [Laravel-native implementation](../../.agents/skills/laravel-engineering/SKILL.md)
- [Evidence-first quality assurance](../../.agents/skills/quality-assurance/SKILL.md)

## ENG-STANDARD gap analysis

| Area | Existing / gap | Resolution |
| --- | --- | --- |
| Authority and Spec Kit alignment | Existing | Reuse constitution, workflow and specification index |
| Project Skills | Missing | Four concise manually discoverable skills |
| Context and handoff | Partial | Issue/PR exact-SHA evidence, no duplicate status store |
| Decisions | Partial | Use existing ADR records and Issues for approved material decisions; no parallel registry |
| Documentation | Partial | Reconcile stale README and constitution status |
| CI concurrency and locked downloads | Existing | Retain |
| Static checks and duplicate tests | Partial | Move static gates before migration/build; full suite once |
| Change filtering and manual recovery | Missing | Conservative draft Markdown-only filtering; full ready/main/manual |
| Browser caching | Missing | Locked Chromium cache experiment; measure before retaining |
| Runtime verification | Blocked | Main CI missing after #18; new exact-head full regression required |

No application, database, permissions, dependencies or publication change is authorized by this standard.
