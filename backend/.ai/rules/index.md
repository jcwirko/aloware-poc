# Project rules index

Read every rule file whose globs match the paths you are about to create or edit.
These rules are project decisions: when a skill or a generic guideline says
otherwise, these rules win.

| Rule file | Globs | Covers |
| --- | --- | --- |
| [architecture.md](architecture.md) | `routes/**`, `app/**` | Request flow and the responsibility of each layer |
| [http.md](http.md) | `routes/api.php`, `app/Http/Controllers/**`, `app/Http/Resources/**` | One endpoint per flow, resource controllers, what a controller may do |
| [validation.md](validation.md) | `app/Http/Requests/**`, `app/Rules/**`, `app/Http/Controllers/**`, `app/Services/**` | Form Requests and custom validation rules |
| [persistence.md](persistence.md) | `app/Models/**`, `app/Factories/**`, `app/Repositories/**` | Building instances with factories and persisting them with repositories |
| [swagger.md](swagger.md) | `app/Swagger/**`, `app/Http/Controllers/**`, `app/Http/Requests/**`, `app/Http/Resources/**`, `routes/api.php` | OpenAPI specification required for every new or changed endpoint |
| [security.md](security.md) | `routes/api.php`, `app/Http/**`, `app/Models/**`, `app/Providers/**`, `app/Swagger/**` | Validated input only, Sanctum Bearer tokens, rate limits, safe output |
| [testing.md](testing.md) | `tests/**`, `app/**` | Test-first (TDD) workflow, unit tests for every new class method, integration tests for every endpoint flow, Sanctum auth in tests |
