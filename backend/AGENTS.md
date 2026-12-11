# Aloware — Voice Agent POC

## Product scope

Build a commercial receptionist demo that checks availability and books meetings.
Read [docs/plan.md](docs/plan.md) before implementing features. Its endpoints are
proposals until implemented. Use English for code, comments, API messages, UI,
voice prompts, and new documentation.

## Responsibilities

- Laravel owns business rules, availability, bookings, Google Calendar integration,
  credentials, and history.
- Python + LiveKit Agents owns voice conversations and calls public Laravel endpoints over
  HTTP for this POC. This service belongs to a later implementation stage.
- PostgreSQL stores backend data.

Audio does not pass through Laravel. Keep credentials on the server. Do not use
Retell. The demo calendar uses `America/Los_Angeles`; store booking instants in UTC.

## Architecture — required reading

Before planning or editing, read [.ai/rules/index.md](.ai/rules/index.md), then
every rule whose globs match the affected files. Search `.ai/rules/` for the
task's keywords to catch relevant rules beyond the path matches.

| Rule | Responsibility |
| --- | --- |
| [.ai/rules/architecture.md](.ai/rules/architecture.md) | Layer responsibilities, request flow, API versioning |
| [.ai/rules/http.md](.ai/rules/http.md) | Routes, controllers, resources |
| [.ai/rules/validation.md](.ai/rules/validation.md) | Form Requests and custom rules |
| [.ai/rules/persistence.md](.ai/rules/persistence.md) | Factories and repositories |
| [.ai/rules/security.md](.ai/rules/security.md) | Validated input, public POC access, safe output |
| [.ai/rules/testing.md](.ai/rules/testing.md) | TDD, unit tests, integration tests |
| [.ai/rules/swagger.md](.ai/rules/swagger.md) | L5-Swagger / OpenAPI for each endpoint |

These project rules take precedence over shared skills and generic conventions.
Do not duplicate or redefine the architecture in tool-specific configuration.

## Shared skills — required when relevant

The source skills live directly in `.agents/`. The `.agents/skills/` entries and
`.codex/skills` are relative links to these sources, not independent copies.
The `.claude/skills/` wrappers use the same shared instructions.

| Task | Read first |
| --- | --- |
| Feature or endpoint flow | [.agents/feature/SKILL.md](.agents/feature/SKILL.md) |
| Feature, fix, or refactor design and self-review | [.agents/design-principles/SKILL.md](.agents/design-principles/SKILL.md) |
| Laravel code, migrations, models, or queries | [.agents/laravel-best-practices/SKILL.md](.agents/laravel-best-practices/SKILL.md) |
| Test design, implementation, or review | [.agents/testing-best-practices/SKILL.md](.agents/testing-best-practices/SKILL.md) |
| Code review | [.agents/code-reviewer/SKILL.md](.agents/code-reviewer/SKILL.md) |
| A user-requested commit | [.agents/commit/SKILL.md](.agents/commit/SKILL.md) |

Read each applicable skill and the supporting files selected by its index before
working. Follow the workflow from the source file rather than recreating it from
memory. Multiple skills can apply to a task. See [.codex/README.md](.codex/README.md)
for Codex discovery and integration details.

## Local environment

Laravel 13 and PHP 8.5, with Nginx and PostgreSQL 17 in Docker Compose.

From `backend/`:

```bash
make up
make down
```

`make up` prepares `.env` when missing, builds the images, installs Composer
dependencies, generates the application key when missing, applies pending
migrations, and starts the services. `make down` preserves the PostgreSQL volume.

Run PHP, Artisan, Composer, and tests inside the `php` service using
`docker compose exec php ...`, never on the host. Tests use in-memory SQLite
(`phpunit.xml`). The queue uses `sync` until background processing is implemented.

Some shared skills contain Make examples from their original template. This
project intentionally has only `make up` and `make down`: use the corresponding
commands through `docker compose exec php` instead. Check that a tool is installed
before using it; do not add Make targets or dependencies just to satisfy a template.
If Docker access is blocked, report which checks could not run. Do not silently
switch to the host's PHP runtime.

## Working agreements

- Keep changes small and follow the implementation stages in the plan.
- Clarify undefined endpoint contracts and business rules before implementation.
  Reuse decisions already approved in the conversation.
- Confirm installed dependency versions before using package APIs.
- Follow the applicable test-first workflow and run relevant checks in Docker.
- Use L5-Swagger to document and manually exercise endpoints.
- The POC API is public: do not add Sanctum middleware, login, or tokens.
  The agent asks only for a contact name when booking; email is optional.
- The POC calendar and schedule are selected by the server in `config/booking.php`.
- Do not add services, dependencies, or tools without a concrete need.
- Do not run `php artisan boost:update` or `boost:install`; they regenerate guidance.
- Do not store secrets in the repository, logs, or responses.
- Do not commit or push changes unless the user asks.
