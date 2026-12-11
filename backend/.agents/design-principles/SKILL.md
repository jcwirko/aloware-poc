---
name: design-principles
description: Apply KISS, DRY, YAGNI, Separation of Concerns, SRP, low coupling with high cohesion, and Fail Fast to every feature and bug fix in this Laravel API, before writing code and again before declaring the work done. Use this skill whenever you plan, implement, refactor, or fix anything in app/, routes/, database/ or tests/, including requests like "agregá un endpoint", "implementá esta feature", "arreglá este bug", "refactorizá esto", "add a model", "fix the failing test", or when reviewing your own diff, even if no principle is named.
---

# Design principles

These principles keep the codebase small, predictable and easy to change. They
pull in different directions at times (DRY can tempt you into premature
abstraction, which YAGNI and KISS warn against), so treat them as a set of
questions that shape a decision, not a checklist to satisfy mechanically. When
two conflict, prefer the simpler, more explicit option and say why.

## Workflow

Apply the principles at two moments. Skipping the first one is how most
over-engineering happens; skipping the second is how duplication and leaks slip
in.

1. **Before writing code**, confirm the request is complete: endpoint,
   validations, response, every action of the flow, business rules and
   authorization (see "Clarify before implementing" in `AGENTS.md`). If
   something is missing or ambiguous, ask the user and wait; do not invent it.
   Then state in two or three lines the smallest change that
   solves the request: which files change, where each responsibility lives,
   and what is deliberately left out. For a bug, name the root cause first, then
   the fix.
2. **Implement** following the principles below and the existing conventions of
   sibling files.
3. **Before declaring the work done**, run the self-review checklist at the end
   of this file against your diff and fix what fails. Mention any principle you
   consciously traded off, in one line, in your final message.

## The principles

### KISS: Keep It Simple

Choose the simplest solution that solves the problem well. Simple code is
cheaper to read, test and change, and in a reviewed or recorded session it is
also easier to explain.

- Prefer Laravel's built-in tools (Form Requests, API Resources, Eloquent
  relationships, queued jobs, events, policies) over custom infrastructure.
- The layers in `.ai/rules/architecture.md` (Form Request, controller,
  Factory, Repository, Service, Adapter, API Resource) are fixed project
  decisions, not over-engineering. Within them, prefer a plain method over an
  extra pattern: add an interface, abstract class or new kind of layer only
  when there is a concrete second use or a real need to swap implementations.
- Prefer early returns over nested conditionals; keep methods short enough to
  read without scrolling.

### DRY: Don't Repeat Yourself

A business rule must have one source of truth. Duplicated rules drift apart and
produce bugs that only show up in one of the copies.

- Put a rule once: a calculation in a Service, a validation in a Form Request
  or a custom Rule, how an instance is built in a Factory, a query in the
  Repository, a status in an enum.
- DRY is about knowledge, not about similar-looking lines. Two pieces of code
  that look alike but change for different reasons should stay separate.
  Extract on the third real repetition, or earlier only when it is the same
  rule.

### YAGNI: You Aren't Gonna Need It

Implement what the current request needs; postpone hypothetical features.
Speculative code still has to be read, tested and maintained, and the guess is
often wrong.

- No configuration flags, extension points, generic base classes or extra
  endpoints "for later".
- No columns, relationships or parameters that nothing uses yet.
- If you believe something will be needed soon, mention it to the user instead
  of building it.

### Separation of Concerns

Each layer handles one kind of concern, so a change in one does not ripple
through the others. The layers and their responsibilities are defined in
`.ai/rules/architecture.md`, `http.md`, `validation.md` and `persistence.md`;
read them before placing new code.

| Concern | Where it lives |
| --- | --- |
| Input validation and authorization | Form Request, custom Rules in `app/Rules/V1` |
| Coordinating the calls of one flow | Controller method (one endpoint per flow) |
| Building a model instance with logic | Factory in `app/Factories/V1` |
| Persistence and queries | Repository in `app/Repositories/V1` |
| Business rules and calculations | Service in `app/Services/V1`, enums |
| External systems | Adapter in `app/Adapters/V1` |
| Output shape | API Resources |
| Side effects outside the request | Queued jobs, events and listeners |

Controllers read like a short sequence of calls: build, persist, dispatch,
return a resource. Any `if`, query or calculation in a controller belongs in
another layer.

### SRP: Single Responsibility Principle

Each class or module has one coherent responsibility and one main reason to
change. If describing a class needs "and", it probably has two.

- Keep pure logic (calculations, decisions) in small classes with no HTTP,
  database or framework dependencies, so they can be unit-tested directly.
- Split a class when two parts change for different reasons or for different
  people, not merely because it is long.

### Low coupling, high cohesion

Group what changes together; depend on as little as possible.

- Pass what a class needs through its constructor or method arguments (Laravel's
  container resolves them) instead of reaching into globals, facades deep in
  domain code, or `app()` calls.
- Depend on data you need, not on whole objects you happen to have. A class that
  needs two values should not receive a request object.
- Keep related code close: an enum next to the model that uses it, a job next to
  the feature that dispatches it, following the existing directory structure.

### Fail Fast

Detect invalid state as early as possible and stop with a clear error, instead of
letting it travel and fail somewhere confusing later.

- Validate all external input at the boundary with Form Requests.
- Use `findOrFail()` / `firstOrFail()` in repositories instead of returning
  `null` and checking it later.
- Use guard clauses and throw specific exceptions when a precondition does not
  hold; let the exception handler turn them into proper HTTP responses.
- Use strict types: typed properties, parameters and return types, enums instead
  of magic strings.
- Do not swallow exceptions. Catch one only at a deliberate boundary where the
  failure must not propagate, and then record it (log or persist a status) so it
  stays visible.
- Use database constraints (foreign keys, unique indexes, non-null columns) so
  invalid data cannot be stored even if application code has a bug.

## Bug fixes

- Reproduce the bug with a failing test first, then make it pass. The test
  documents the bug and protects against regressions.
- Fix the root cause in the one place that owns the rule (DRY). Avoid patching
  symptoms at each call site.
- Keep the change minimal (KISS, YAGNI): no unrelated refactors in a bug fix. If
  you spot other problems, mention them instead of fixing them in the same
  change.

## Self-review checklist

Before declaring a feature or fix done, check the diff:

- [ ] Is there a simpler way that solves the same request? (KISS)
- [ ] Is every business rule defined in exactly one place? (DRY)
- [ ] Does anything exist only for a hypothetical future need? (YAGNI)
- [ ] Does each piece live in the layer `.ai/rules` assigns to it, with no
      validation, query or business decision in the controller? (Separation
      of Concerns)
- [ ] Can each new class be described without "and"? (SRP)
- [ ] Does each class receive only what it needs, through its constructor or
      arguments? (Low coupling, high cohesion)
- [ ] Is invalid input or state rejected at the earliest point, with no silently
      swallowed exceptions? (Fail Fast)
- [ ] Does every public method of every new class have unit tests for each
      branch, and does every new endpoint have an integration test of its
      full flow, including failure paths? (`.ai/rules/testing.md`)
- [ ] Does every new or changed endpoint have its Swagger specification
      updated, and does `make swagger` succeed?
