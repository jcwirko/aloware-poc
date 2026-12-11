# Review checklist

Each section lists what to check and why. Severity hints: **C** critical,
**M** major, **m** minor. Adjust them to the real impact. The rules behind
each check live in `.ai/rules/`; read them when a finding depends on detail.

## Contents

1. Versioning and placement
2. Routes and controllers
3. Validation
4. Persistence
5. Services, adapters and side effects
6. Responses and Swagger
7. Laravel pitfalls
8. Correctness
9. Security
10. Tests
11. Migrations and configuration
12. Naming

## 1. Versioning and placement

- **M** An API class lives outside its `V1` folder or namespace: controllers
  (`App\Http\Controllers\V1`), requests, resources, rules, factories,
  repositories, services, adapters, Swagger classes, unit and integration
  tests. Models, the enums they cast to, `database/` and providers stay
  unversioned.
- **M** A new route is outside the `v1` group in `routes/api.php`, or is
  declared in `routes/web.php`.
- **M** New code creates a base folder or a layer that `.ai/rules/architecture.md`
  does not define.

## 2. Routes and controllers

- **M** One flow is split across several endpoints, or one endpoint serves
  unrelated flows. Each flow has exactly one endpoint that triggers all of its
  actions.
- **M** The controller contains an `if`, a query, a calculation, a loop over
  business data or a `try/catch` for business errors. It only coordinates:
  build, persist, dispatch, return a Resource.
- **M** The controller is not a resource controller in
  `App\Http\Controllers\V1`, or uses method names outside
  `index/store/show/update/destroy` without a reason.
- **M** Dependencies are resolved with `app()`, `resolve()` or `new` for
  anything beyond a plain model, instead of constructor injection.

```php
// Bad: the controller decides and queries
public function store(StoreUserRequest $request): JsonResponse
{
    if (User::where('email', $request->email)->exists()) {
        return response()->json(['message' => 'Taken'], 422);
    }
    $user = User::create($request->all());

    return response()->json($user, 201);
}

// Good: validation in the Form Request, persistence in the Repository
public function store(StoreUserRequest $request): JsonResponse
{
    $user = $this->userRepository->save(new User($request->validated()));

    return UserResource::make($user)->response()->setStatusCode(Response::HTTP_CREATED);
}
```

## 3. Validation

- **M** Input is read with `$request->all()`, `$request->input()` or
  `$request->get()` instead of `$request->validated()`.
- **M** Validation lives in the controller, a Service or a Repository instead
  of the Form Request.
- **M** A custom check is a closure or inline logic instead of a Rule in
  `App\Rules\V1` implementing `ValidationRule`.
- **M** `authorize()` returns `true` on an endpoint that needs authorization.
- **m** Missing type, length or format constraints (`string`, `max:`,
  `email`, `integer`, `exists:`) that the database column implies.

## 4. Persistence

- **M** Eloquent queries, `save()`, `create()` or `DB::` calls outside a
  Repository in `App\Repositories\V1`.
- **M** A Factory saves the instance, or a Repository builds it with business
  logic. Factories build, Repositories persist.
- **M** A lookup returns `null` to be checked later instead of `findOrFail()`
  or `firstOrFail()` (Fail Fast).
- **M** Several writes that must succeed together are not in a transaction.
- **m** An interface with a single implementation and no real need to swap it.

## 5. Services, adapters and side effects

- **M** Business rules duplicated in two places instead of one Service, Rule
  or enum (DRY).
- **M** An external system is called directly from a controller or Service
  instead of an Adapter in `App\Adapters\V1`.
- **M** A slow or failure-prone side effect (mail, external HTTP) runs inside
  the request instead of a queued job, or a job has no failure handling when
  the flow needs to record the failure.
- **M** An exception is swallowed without logging or persisting the failure.

## 6. Responses and Swagger

- **C** The Resource exposes a field that must stay private (passwords,
  tokens, internal flags).
- **M** The endpoint returns `response()->json($model)` or an array instead of
  an API Resource.
- **M** The status code does not match the action: `201` for creation, `204`
  for deletion without body, `422` validation, `404` missing, `403` forbidden.
- **M** A new or changed endpoint has no Swagger class in
  `app/Swagger/V1/<Resource>/<Method><Resource>Swagger.php`, the class is not
  applied as an attribute on the controller method, or its path, request body,
  responses or `operationId` differ from the real endpoint.

## 7. Laravel pitfalls

- **M** N+1 queries: relationships used in loops or Resources without
  `with()` / `load()`, or `whenLoaded()` missing in the Resource.
- **M** Mass assignment: model without `$fillable` (or with `$guarded = []`)
  filled from request data.
- **M** `env()` called outside `config/` files.
- **M** Dates or money compared as strings; floats used for money.
- **m** Queries in a loop that a single query or `whereIn` can replace.

## 8. Correctness

- **C** The result is wrong for a normal input: inverted condition, off-by-one
  boundary, wrong field, wrong status.
- **M** Edge cases ignored: empty collections, zero, duplicates, concurrent
  requests, missing related records.
- **M** A failure leaves partial data behind.

## 9. Security

- **C** Missing authorization: a user can read or change another user's data.
- **C** Raw SQL with interpolated input (`whereRaw`, `DB::select` with
  concatenation).
- **C** Secrets committed, logged or returned.
- **M** Unvalidated input reaches a query, a file path or an external call.
- **C** Request data read with `all()`, `input()` or `get()` instead of
  `validated()`/`safe()`, or passed straight to `create()`/`fill()`/`update()`.
- **C** A route that should be protected is missing `auth:sanctum`, or a
  token, password or hidden attribute is returned in a response.
- **M** A route outside the `throttle:api` limiter, or a login route without
  `throttle:login` (see `.ai/rules/security.md`).
- **M** A Resource returns `parent::toArray()` or the model instead of listing
  fields explicitly.

## 10. Tests

- **M** A new class has public methods without unit tests in
  `tests/Unit/<Layer>/V1`, or a branch of a method is not covered.
- **M** A unit test touches the database or a real external service instead of
  mocking the dependency (`Mockery::mock`, `$this->mock`, Laravel fakes).
- **M** A new or changed endpoint has no integration test in
  `tests/Integration/V1/<Resource>/<Method><Resource>Test.php`, or it does not
  assert status, JSON, persisted state and every side effect.
- **M** Failure paths are missing: `422` per relevant rule, `404`, `401`/`403`
  when authorization applies, and no partial data after a failure.
- **m** Test names that do not describe behavior, or one test checking several
  unrelated behaviors.

```php
// Bad: unit test hitting the database
test('returns false when there is stock', function () {
    Product::factory()->create(['stock' => 5]);
    expect(app(StockChecker::class)->isOutOfStock(1))->toBeFalse();
});

// Good: the dependency is mocked and drives the branch
test('returns false when there is stock available', function () {
    $stockService = Mockery::mock(StockService::class);
    $stockService->shouldReceive('getAvailable')->once()->with(10)->andReturn(5);

    expect((new StockChecker($stockService))->isOutOfStock(10))->toBeFalse();
});
```

## 11. Migrations and configuration

- **C** An already-committed migration is edited instead of adding a new one.
- **M** Missing foreign keys, unique indexes or `NOT NULL` that the business
  rules require.
- **M** `down()` does not revert `up()`.
- **M** A new environment variable is not added to `.env.example`.

## 12. Naming

- **m** Names that do not follow `.ai/rules` conventions:
  `Store<Resource>Request`, `<Resource>Factory`, `<Resource>Repository`,
  `<Method><Resource>Swagger`, `<Method><Resource>Test`.
- **m** Vague names (`data`, `handle2`, `Helper`) or booleans not phrased as
  questions (`isPaid`, `hasNotification`).
