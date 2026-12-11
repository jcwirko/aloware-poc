# Codex project integration

Read [../AGENTS.md](../AGENTS.md) before working on the backend. It links to the
architecture in [../.ai/rules/index.md](../.ai/rules/index.md) and maps each task
to its shared skill.

## Shared sources

The canonical skill directories remain in `backend/.agents/<skill>/`.

- `backend/.agents/skills/<skill>` links to `../<skill>` so Codex can discover
  skills when launched from the backend and existing Claude wrappers can resolve
  their `.agents/skills/...` references.
- `backend/.codex/skills` links to `../.agents/skills` as a tool-specific entry
  point. Actual Codex skill discovery uses `.agents/skills`.
- `config.toml` explicitly enables the shared skills by name. It does not change
  models, approvals, sandbox permissions, or global configuration.

Do not copy shared skill bodies into `.codex/`. Resolve architecture and workflow
paths from `backend/`. Read the selected source `SKILL.md` and its referenced
rules before executing the workflow.

The root `AGENTS.md` explicitly points to the backend instructions and skill
sources for sessions started from the monorepo root. Automatic local skill
discovery requires starting Codex from `backend/`; discovery does not search
descendant folders. Claude continues to use `CLAUDE.md`, which references the same
backend `AGENTS.md`.

## Project-specific workflow

Use `docs/plan.md` as the product scope. The Makefile has only `up` and `down`;
translate template Make examples into commands inside the `php` Compose service.
Do not introduce missing tools or new commands just to match a shared template.
Only delegate when the current instructions authorize it; otherwise perform the
test-writing or review steps directly using the corresponding shared guidance.

## Verification

Verify that each linked `SKILL.md`, its relative supporting files, and the
architecture references resolve. Restart Codex if its skill list does not refresh
after these files change. Project-local configuration is loaded for trusted
projects; links and `AGENTS.md` do not grant additional permissions.

References:

- [Codex skill discovery](https://developers.openai.com/codex/skills)
- [Codex configuration](https://developers.openai.com/codex/config-reference)
- [AGENTS.md discovery](https://developers.openai.com/codex/guides/agents-md)
