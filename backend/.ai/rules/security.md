# Security

Security decisions for this API. They complement `validation.md` (input) and
`http.md` (controllers); generic Laravel security advice in skills applies only
where it does not contradict this file.

## Input

Only validated data reaches the rest of the application, so a field the Form
Request does not declare can never be persisted or used.

- Read input only through `$request->validated()` or `$request->safe()`
  (`->only()`, `->except()`), in every layer. Never use `$request->all()`,
  `$request->input()`, `$request->get()` or `$request->except()` on the raw
  request.
- Never pass request data straight to `Model::create()`, `fill()` or
  `update()`; pass the validated array (or the instance built by a Factory).
- Models declare `#[Fillable([...])]` (or `$fillable`) with only the attributes
  a client may set. Never use `$guarded = []`, and never make privilege
  attributes (role, admin flags, ownership ids) fillable from a request.

```php
// Incorrect
$user = User::create($request->all());

// Correct
$user = $this->userRepository->save(new User($request->validated()));
```

## Public POC access

The current POC intentionally exposes public endpoints. The user explicitly
chose a simple demo without Sanctum, login, sessions, or Bearer tokens.

- Do not apply `auth:sanctum` or add login/logout endpoints for this scope.
- Public Form Requests return `true` from `authorize()`.
- Swagger declares public operations with `security: []`; no Bearer scheme is
  required by the POC.
- The server selects the single demo calendar. Client-supplied calendar IDs,
  timezones, or meeting durations must not override the server configuration.
- A booking requires only the contact name and its scheduling data. Email is
  optional; the agent must not ask for it to complete a booking.
- Availability responses expose slots, never stored contact details or booking
  records. Credentials for external services remain server-side.

## Rate limiting

The `api` limiter is defined in `AppServiceProvider::boot()` and applied to the
`v1` group using `throttle:api`.

| Limiter | Limit | Key | Applied to |
| --- | --- | --- | --- |
| `api` | 60 requests per minute | request IP | the whole `v1` group |

A throttled request receives `429` as JSON. Document that response in Swagger.
Keep this existing project limit unless the user changes it.

## Output

- Responses are API Resources that list each returned field explicitly. Never
  return a model, `$model->toArray()` or `parent::toArray()`, so a new column
  is never exposed by accident.
- Sensitive attributes (passwords, tokens, secrets) are in the model's
  `#[Hidden([...])]` and are never added to a Resource.
- `APP_DEBUG` is `false` outside local development, so error responses carry no
  stack trace, query or file path.

## Tests

The integration tests prove that public endpoints work without authentication,
reject invalid input, ignore undeclared control fields, and keep responses free
of contact details or credentials. Do not add authentication or tenant-role
fixtures to the single-calendar POC.
