# HTTP: endpoints and controllers

## One endpoint per flow

A flow is everything that must happen as a consequence of one user action. It
can involve several actions, and all of them run behind a single endpoint. The
client never has to call a second endpoint to complete the flow.

Example: creating a user that must also receive a welcome email is one flow.
`POST /api/v1/users` validates, creates and persists the user, and dispatches the
email. There is no separate endpoint to send that email.

## Resource controllers

- Use one controller per resource in `app/Http/Controllers/V1`
  (`App\Http\Controllers\V1\UserController`), with the standard
  resource methods (`index`, `show`, `store`, `update`, `destroy`). Register
  them inside the `v1` route group with `Route::apiResource()` when the methods
  match, or with explicit routes otherwise (see "API versioning" in
  `architecture.md`).
- Each controller method serves exactly one endpoint.
- Responses are always API Resources (`UserResource`, `UserResource::collection()`).

## What a controller may do

A controller coordinates. It calls the other layers in order and returns the
response. It contains no flow logic of its own.

Allowed:

- Receive the validated Form Request.
- Build a simple model instance directly with `new Model(...)` from the
  validated data, when creating it needs no logic.
- Call a Factory, a Repository, Services and Adapters, injected through the
  constructor or the method signature.
- Dispatch a job or an event that belongs to the flow.
- Return an API Resource with the right status code.

Not allowed:

- Validation (`$request->validate()`, `Validator::make()`); it belongs in the
  Form Request.
- Business decisions: `if`/`match`/loops over domain data, calculations, state
  changes. Move them to a Service or a Factory.
- Queries or persistence (`Model::where()`, `->save()`, `->create()`,
  `DB::`); they belong in the Repository.
- Building an instance that needs logic (defaults, derived values, related
  data); it belongs in a Factory.

## Example

```php
namespace App\Http\Controllers\V1;

class UserController extends Controller
{
    public function __construct(
        private readonly UserFactory $userFactory,
        private readonly UserRepository $userRepository,
    ) {}

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->userFactory->make($request->validated());

        $user = $this->userRepository->save($user);

        SendWelcomeEmail::dispatch($user);

        return UserResource::make($user)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
```

When creating the instance is trivial, the controller can skip the factory:

```php
$user = $this->userRepository->save(new User($request->validated()));
```
