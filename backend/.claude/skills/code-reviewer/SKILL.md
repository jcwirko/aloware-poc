---
name: code-reviewer
description: Review changes in this Laravel API against the project rules in .ai/rules (V1 versioning, one endpoint per flow, coordinating controllers, Form Requests and Rules, Factories and Repositories, Swagger, unit and integration tests), the design principles and common Laravel pitfalls, and produce a prioritized report with file:line findings and a verdict. Use this skill whenever the user asks to review, audit or check code, such as "revisá el último commit", "revisá la rama", "revisá este cambio", "review the diff", "hacé code review del PR", "¿está bien este endpoint?", or before declaring a feature, fix or refactor finished, even if the word "review" is not used.
---

Before performing any task, read and follow all instructions defined in the
shared skill file `.agents/skills/code-reviewer/SKILL.md` and in `AGENTS.md`.
Resolve both paths from the repository root (the directory that contains this
`.claude/` folder), not from the current working directory. The shared skill's
`references/` files live next to it, in
`.agents/skills/code-reviewer/references/`.

If the shared skill file is missing or unavailable, notify the user before
proceeding.
