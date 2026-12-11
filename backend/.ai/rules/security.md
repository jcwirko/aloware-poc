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

## Authentication

The API authenticates with Laravel Sanctum personal access tokens sent as
`Authorization: Bearer <token>`. There are no session or cookie logins.

- Protected routes use the `auth:sanctum` middleware inside the `v1` group.
  Routes are protected by default; leave a route public only when the request
  says so (for example, login and registration).
- The login endpoint issues a token with `$user->createToken(...)` and returns
  the plain-text token only once, in that response. Never return a token, its
  hash or the user's password anywhere else.
- Logout revokes the current token (`$request->user()->currentAccessToken()->delete()`).
- An unauthenticated request receives `401` as JSON.
- Swagger declares a `bearerAuth` security scheme (`type: http`,
  `scheme: bearer`) in `app/Swagger/OpenApi.php`, and every protected
  endpoint references it with `security: [['bearerAuth' => []]]` and
  documents the `401` response.

## Rate limiting

Every API route is rate limited. The limiters are defined in one place,
`AppServiceProvider::boot()`, with `RateLimiter::for()`:

| Limiter | Limit | Key | Applied to |
| --- | --- | --- | --- |
| `api` | 60 requests per minute | authenticated user id, else the IP | the whole `v1` group (`throttle:api`) |
| `login` | 5 requests per minute per email, and 5 per minute per IP | two separate counters: the lowercased email, and the IP | the login route (`throttle:login`), on top of `api` |

```php
RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
    ->by($request->user()?->id ?: $request->ip()));

RateLimiter::for('login', function (Request $request): array {
    $email = $request->input('email');

    return [
        Limit::perMinute(5)->by('email:'.Str::lower(is_string($email) ? $email : '')),
        Limit::perMinute(5)->by('ip:'.$request->ip()),
    ];
});
```

The login limiter runs before the Form Request, so it is the one place that
reads the raw input (`$request->input('email')`). It only uses the value as a
throttle key, and checks that it is a string, so a malformed payload still
reaches validation and gets `422`.

- A throttled request receives `429` as JSON. Swagger documents `429` on the
  login endpoint.
- Do not change a limit or add a limiter without the user's approval; add the
  new one to the table above.

## Output

- Responses are API Resources that list each returned field explicitly. Never
  return a model, `$model->toArray()` or `parent::toArray()`, so a new column
  is never exposed by accident.
- Sensitive attributes (passwords, tokens, secrets) are in the model's
  `#[Hidden([...])]` and are never added to a Resource.
- `APP_DEBUG` is `false` outside local development, so error responses carry no
  stack trace, query or file path.

## Tests

The integration tests of an endpoint (see `testing.md`) also cover:

- `401` without a token on every protected endpoint.
- `403` or `404` when the user tries to read or change another user's data.
- `429` on the login endpoint after the limit is exceeded.
- That an undeclared or privileged field in the payload is not persisted.
