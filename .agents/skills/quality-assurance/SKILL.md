---
name: quality-assurance
description: Evidence-first quality assurance for Muzik OS. Read manually when relevant.
---

# Evidence-first quality assurance

Map positive, negative, stale and boundary cases to acceptance. Run locked static checks before expensive work where possible; targeted development tests are not final regression. Review actual formatter patch and exact-SHA diagnostics; never relax checks or update accepted baselines to hide defects. Record full vs filtered CI, audit findings and unexecuted gates. Apply Detect → Diagnose → Correct → Verify → Learn → Prevent to repeated failures. See [verification](../../../docs/engineering/verification.md).

Respect generated-code prerequisites: the locked Vite build generates Wayfinder routes/actions; TypeScript runs after build, while formatting gates run earlier. Never infer a task is independent from its name alone.
