# Testing

Every feature, endpoint or bug fix ships with both kinds of tests in the same
change. The two levels answer different questions, so neither replaces the
other:

- **Unit tests** prove that each method of a new class behaves correctly in
  every scenario, branch by branch, in isolation: no database and no external
  calls. When one fails, it points at the exact method that broke.
- **Integration tests** prove that the whole flow behind an endpoint works
  together: HTTP, validation, persistence and side effects.

Tests use Pest and both suites boot Laravel (`tests/Pest.php`). Only the
Integration suite uses `RefreshDatabase` on an in-memory SQLite database
(`phpunit.xml`); unit tests never touch the database.

## Test-first

Tests are written before the code they cover (TDD), from the outside in:

1. **Red, integration.** From the contract agreed when clarifying the request
   (endpoint, input, responses, side effects, failure paths), write the
   integration tests of the endpoint. They fail because the endpoint does not
   exist yet.
2. **Red, unit.** Before writing each class that needs unit tests, write its
   tests against the public methods and constructor dependencies stated in the
   plan. They fail because the class or the behavior does not exist yet.
3. **Green.** Write the minimum code that makes the failing tests pass, class
   by class, until the integration tests pass too.
4. **Refactor** while every test stays green.

- A red test must fail for the right reason: the missing route, class or
  behavior, never a typo or a broken assertion. Run it and read the failure
  before writing the code.
- Tests assert the contract, not the implementation. When a test and the code
  disagree, the contract decides: fix the test only if it contradicts the
  contract, ask the user if the contract is ambiguous, and never weaken a test
  to make it pass.
- Bug fixes follow the same cycle: the first step is the failing test that
  reproduces the bug.

## Layout

```text
tests/
├── Unit/                         # mirrors app/, including the version
│   ├── Factories/V1/UserFactoryTest.php
│   ├── Repositories/V1/UserRepositoryTest.php
│   ├── Rules/V1/NotDisposableEmailTest.php
│   └── Services/V1/...Test.php
└── Integration/                  # one file per endpoint, by version and resource
    └── V1/
        └── User/
            ├── StoreUserTest.php
            └── ShowUserTest.php
```

- Unit test path mirrors the class: `app/Repositories/V1/UserRepository.php` ->
  `tests/Unit/Repositories/V1/UserRepositoryTest.php`.
- Integration test per endpoint: `tests/Integration/V1/<Resource>/<Method><Resource>Test.php`,
  matching the controller method and the Swagger class names.
- Create unit tests with `php artisan make:test --pest --unit <Folder>/V1/<Name>Test`.
  `make:test` without `--unit` writes to `tests/Feature`, which does not exist
  here, so create integration test files directly in `tests/Integration/V1`,
  following their siblings.

## Unit tests

A unit test isolates one method and drives it through every scenario. Every
dependency that reaches the database or an external system (repositories,
adapters, mail, HTTP clients, other services) is replaced by a mock, and the
value the mock returns decides which branch runs. That is what makes each
`if` testable on its own, fast and deterministic.

Test every public method of every new or changed class in the flow:
services, factories, repositories, adapters, custom Rules, jobs, enums with
behavior. Controllers and Form Requests are not unit-tested: they only
coordinate and declare rules, and integration tests cover them.

For each method, cover:

- Every branch: each `if`, `match` case, guard clause and early return gets at
  least one test, driven by what the mocked dependency returns.
- The return value and its type (model, collection, enum, DTO, `bool`, `null`).
- Exceptions: the method throws the expected exception for invalid input or
  state, including when a dependency throws (Fail Fast).
- Boundary values when the logic compares numbers, dates or lengths.
- Interactions that matter: a dependency is called (or not called) with the
  expected arguments, using `shouldReceive(...)->once()->with(...)` or
  `shouldNotReceive(...)`.

### Mocking dependencies to drive each scenario

Given a method whose result depends on what a dependency returns:

```php
namespace App\Services\V1;

class StockChecker
{
    public function __construct(private readonly StockService $stockService) {}

    public function isOutOfStock(int $productId): bool
    {
        $available = $this->stockService->getAvailable($productId);

        if ($available > 0) {
            return false;
        }

        return true;
    }
}
```

Mock `getAvailable()` and write one test per scenario:

```php
use App\Services\V1\StockChecker;
use App\Services\V1\StockService;

test('returns false when there is stock available', function () {
    $stockService = Mockery::mock(StockService::class);
    $stockService->shouldReceive('getAvailable')->once()->with(10)->andReturn(5);

    expect((new StockChecker($stockService))->isOutOfStock(10))->toBeFalse();
});

test('returns true when the available stock is zero', function () {
    $stockService = Mockery::mock(StockService::class);
    $stockService->shouldReceive('getAvailable')->once()->with(10)->andReturn(0);

    expect((new StockChecker($stockService))->isOutOfStock(10))->toBeTrue();
});
```

Mock the direct dependencies of the class under test, built through its
constructor. When the class is resolved from the container, bind the mock with
`$this->mock(StockService::class, fn ($mock) => ...)`. Use Laravel fakes for
framework boundaries (`Mail::fake()`, `Queue::fake()`, `Http::fake()`,
`Event::fake()`).

### By kind of class

| Class | What to mock | What to assert |
| --- | --- | --- |
| Service | Repositories, adapters and other services it calls | The result of each branch, exceptions, calls to its dependencies |
| Factory | Services it calls, if any | The built instance has the right attributes and is not persisted |
| Repository | The model or query it calls (`Mockery::mock(User::class)`) | It calls the right persistence method (`save`, `delete`) and returns the model |
| Adapter | The external client (`Http::fake()`, mocked SDK client) | The request it sends and how it maps responses and errors |
| Rule | Nothing, or the repository it queries | `validate()` passes for valid values and calls `$fail` for each invalid case |
| Job | The services and adapters it calls | `handle()` calls them; failure paths and `failed()` update the state they own |

A repository's query methods hit the database by definition; their behavior
against real data is covered by the integration test of the endpoint that uses
them.

Testing a custom Rule directly:

```php
test('fails for a disposable email domain', function () {
    $failed = false;

    (new NotDisposableEmail())->validate('email', 'jane@mailinator.com', function () use (&$failed) {
        $failed = true;
    });

    expect($failed)->toBeTrue();
});
```

## Integration tests

Test the complete flow through the HTTP endpoint, as a client would call it,
with the real database and the real classes. Fake only what leaves the system
(mail, external HTTP), so the test proves that every piece works together:

- Call the endpoint with `postJson`, `getJson`, `putJson`, `deleteJson`.
- Assert the status code and the JSON structure and values, which must match
  the API Resource and the Swagger specification.
- Assert the persisted state with `assertDatabaseHas` / `assertDatabaseMissing`
  / `assertDatabaseCount`.
- Assert every side effect of the flow. Fake the boundary (`Mail::fake()`,
  `Queue::fake()`, `Notification::fake()`, `Event::fake()`, `Http::fake()`)
  and assert it happened (`Mail::assertSent()`, `Queue::assertPushed()`...).
  To prove a queued step really runs, let the job execute (the test queue is
  `sync`) and fake only the outermost boundary, such as mail.
- Cover the failure paths of the endpoint: `422` for each relevant validation
  rule, `404` for missing resources, `401`/`403` when authorization applies,
  and that a failure leaves no partial data behind.

```php
test('creates a user and sends the welcome email', function () {
    Mail::fake();

    $response = $this->postJson('/api/v1/users', [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'secret-password',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.email', 'jane@example.com');

    $this->assertDatabaseHas('users', ['email' => 'jane@example.com']);

    Mail::assertSent(WelcomeMail::class, fn (WelcomeMail $mail) => $mail->hasTo('jane@example.com'));
});
```

### Authentication

Protected endpoints authenticate with Sanctum tokens (`.ai/rules/security.md`).

- Authenticate the request with `Sanctum::actingAs($user)` in tests of
  protected endpoints; it does not create a real token.
- Every protected endpoint has a test without `actingAs` that asserts `401`.
- Login and logout tests use the real token: log in through the endpoint,
  then send it with `$this->withToken($token)` and assert what it can access
  (or that it no longer can, after logout).

```php
test('returns 401 without a token', function () {
    $this->getJson('/api/v1/users/1')->assertUnauthorized();
});

test('shows the authenticated user', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson("/api/v1/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});
```

## Conventions

- Name tests by behavior, in lowercase sentences: `test('returns 422 when the email is already taken')`.
- Build data with model factories, using their states when they exist:
  `User::factory()->create()` in integration tests, `User::factory()->make()`
  (unsaved) in unit tests.
- One behavior per test. Prefer several small tests over one test with many
  unrelated assertions.
- Bug fixes start with a failing test that reproduces the bug (see
  "Test-first"), at the level where the bug lives (unit) and, when the bug is
  visible through an endpoint, an integration test as well.

## Running

| Command | Runs |
| --- | --- |
| `make test` | Every suite |
| `make test-unit` | `tests/Unit` |
| `make test-integration` | `tests/Integration` |
| `make test f=<filter>` | Tests whose name matches the filter |
