---
name: code-reviewer
description: Review changes in this Laravel API against the project rules in .ai/rules (V1 versioning, one endpoint per flow, coordinating controllers, Form Requests and Rules, Factories and Repositories, Swagger, unit and integration tests), the design principles and common Laravel pitfalls, and produce a prioritized report with file:line findings and a verdict. Use this skill whenever the user asks to review, audit or check code, such as "revisá el último commit", "revisá la rama", "revisá este cambio", "review the diff", "hacé code review del PR", "¿está bien este endpoint?", or before declaring a feature, fix or refactor finished, even if the word "review" is not used.
---

<!-- Workflow and report shape adapted from jeffallan/claude-skills code-reviewer (MIT). -->

# Code Reviewer

Review changes as a senior engineer who knows this codebase. The goal is to
catch what Pint and PHPStan cannot: code in the wrong layer, a missing V1
namespace, a controller that decides things, missing tests or Swagger,
business-logic bugs and Laravel pitfalls. Feedback must be specific,
actionable and prioritized, so the author fixes the important things first.

The review does not change code: do not edit files and do not run `make pint`
or anything else that writes. Reading (`git diff`, `git log`, `git show`, file
reads) is fine, and so are the read-only checks `make lint-check`,
`make analyse`, `make test` and `make swagger`; include their result in the
report.

## Sources of truth

Read before judging, because the checklist only summarizes them:

- `AGENTS.md`: scope, clarify-before-implementing, environment.
- `.ai/rules/index.md` and every rule file whose globs match the changed
  paths (`architecture.md`, `http.md`, `validation.md`, `persistence.md`,
  `swagger.md`, `security.md`, `testing.md`). These rules win over generic advice.
- `.agents/skills/design-principles/SKILL.md`: the self-review checklist.
- `references/checklist.md` (next to this file): concrete checks with bad and
  good examples. Load it at the start of every review.
- `references/report-template.md` (next to this file): the report format.

## Workflow

1. **Scope.** Decide what to review, in this order: what the user named (files,
   commit, branch, PR via `gh pr diff`), else the staged diff, else the working
   diff, else the current branch against `main`. Say which scope you used.
2. **Intent.** Summarize in one sentence what the change is meant to do. If you
   cannot, ask the user before reviewing: a review without the why produces
   wrong findings.
3. **Structure.** For each changed file, identify its layer (route, Form
   Request, Rule, controller, Factory, Repository, Service, Adapter, API
   Resource, Swagger class, job, model, migration, test) and check that it
   lives where `.ai/rules/architecture.md` puts it, with the `V1` folder and
   namespace when it is an API class.
4. **Details.** Apply `references/checklist.md`: correctness and edge cases,
   validation, persistence, Laravel pitfalls, security, naming. Read the
   callers and collaborators of changed code, not only the diff lines, because
   many bugs live at the boundary.
5. **Contract.** For every new or changed endpoint, compare route, Form
   Request, API Resource, Swagger class and integration test: they must
   describe the same path, fields, status codes and errors.
6. **Tests.** Check `.ai/rules/testing.md` as carefully as production code:
   unit tests for every public method of every new class with mocked
   dependencies and one test per branch, and an integration test per endpoint
   covering the full flow, side effects and failure paths.
7. **Checks.** Run `make lint-check`, `make analyse` and `make test` (and
   `make swagger` when Swagger changed). If the containers are down, say so and
   list the commands as pending instead of skipping them silently.
8. **Report.** Write the report with `references/report-template.md`. Raise a
   critical finding as soon as you find it instead of holding it to the end.

## Judgment

- Report only findings you can point to: file, line, and why it matters here.
  If something is a guess, put it under questions.
- A finding is something the author should change. If you looked at something
  and concluded it is fine, leave it out, or mention it under "done well" when
  it is worth keeping. Listing non-issues dilutes the findings that matter.
- Do not comment on formatting: Pint owns it. Do not block on personal
  preference when the code follows the documented rules.
- Do not ask for abstractions the rules do not require (interfaces with one
  implementation, base classes, extra layers): that breaks KISS and YAGNI.
- If the author explained a non-obvious choice (comment, commit, PR text),
  acknowledge it before proposing an alternative.
- Name what is done well, specifically. It tells the author which patterns to
  keep.
- Write the report in the language the user is using.
