---
name: feature
description: Run the full workflow to implement a feature or fix an endpoint in this Laravel API, from clarifying the request to a reviewed, tested change: clarify, plan, failing integration tests from the contract, each V1 layer built test-first with its unit tests, Swagger, checks, and review. Use this skill whenever the user asks to build, add or change an endpoint, flow or business behavior, such as "implementá esta feature", "agregá el endpoint para...", "creá el flujo de...", "add an endpoint", "build this feature", or "/feature", even if the workflow is not mentioned.
---

Before performing any task, read and follow all instructions defined in the
shared skill file `.agents/skills/feature/SKILL.md` and in `AGENTS.md`.
Resolve both paths from the repository root (the directory that contains this
`.claude/` folder), not from the current working directory.

In this tool, the `test-writer` and `reviewer` agents the shared skill
mentions are defined in `.claude/agents/`.

If the shared skill file is missing or unavailable, notify the user before
proceeding.
