# Report template

Use this structure. Omit a section only when it is empty, except the summary,
the verdict and the checks, which are always present.

```markdown
# Code review: <scope>

**Scope:** <staged diff | working diff | branch vs main | PR #n | commit | files>
**Intent:** <one sentence: what the change is meant to do>
**Verdict:** Approve | Request changes | Comment

## Critical (must fix)

1. `path/to/File.php:42`: <category>: <problem>.
   - **Why:** <impact: data loss, wrong result, security, broken contract>.
   - **Fix:** <concrete change, with a short code example when it helps>.

## Major (should fix)

1. `path/to/File.php:10`: <category>: <problem>.
   - **Why:** <impact>.
   - **Fix:** <concrete change>.

## Minor (nice to have)

- `path/to/File.php:7`: <problem and suggestion in one line>.

## Contract

- <endpoint>: route, Form Request, Resource, Swagger and integration test
  <match | differ in ...>.

## Tests

- Unit: <which classes and branches are covered or missing>.
- Integration: <which endpoints are covered or missing; side effects and
  failure paths>.

## Done well

- <specific pattern worth keeping, with file>.

## Questions

- <specific question the author can answer>.

## Checks

| Command | Result |
| --- | --- |
| `make lint-check` | pass / fail (summary) / not run (reason) |
| `make analyse` | ... |
| `make test` | ... |
| `make swagger` | ... (only when Swagger changed) |
```

## Verdict

| Verdict | When |
| --- | --- |
| Approve | No critical or major findings and every check passes |
| Request changes | At least one critical or major finding, or a failing check |
| Comment | No blocking findings, but open questions need answers |

## Severity

| Severity | Meaning | Examples |
| --- | --- | --- |
| Critical | Security risk, data loss, wrong business result, broken contract | Missing authorization, raw SQL with input, edited old migration, Resource exposing a hidden field, failure leaving partial data |
| Major | Architecture, performance or test gap that will cost later | Query or `if` in a controller, `$request->all()`, missing `V1` namespace, N+1, endpoint without integration test, new class without unit tests, Swagger out of sync |
| Minor | Naming, readability, small improvements | Naming convention, magic number, test name not describing behavior |

Before sending, check that every critical and major finding has a file:line,
an impact and a concrete fix, and that the verdict matches the findings and
the checks.
