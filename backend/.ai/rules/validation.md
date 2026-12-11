# Validation

All input validation lives in Form Requests. A controller or service never
validates input itself, so invalid data is rejected at the boundary before any
other layer runs (Fail Fast) and every rule for an endpoint is in one file.

## Form Requests

- Create one Form Request per endpoint that receives input, under the API
  version: `php artisan make:request V1/StoreUserRequest --no-interaction`
  (`App\Http\Requests\V1\StoreUserRequest`).
- Put every rule in `rules()` and authorization in `authorize()`.
- Use array syntax for rules (`['required', 'string', 'max:255']`), following
  sibling Form Requests.
- Controllers read input only through `$request->validated()` (or
  `$request->safe()`), never through `$request->all()` or `$request->input()`.
- Use `messages()` or `attributes()` only when the default message is unclear.

## Custom rules

When no built-in rule covers a validation, create a Laravel rule class and use
it inside the Form Request:

```bash
php artisan make:rule V1/<RuleName> --no-interaction
```

- Rules live in `app/Rules/V1` (`App\Rules\V1`) and implement
  `Illuminate\Contracts\Validation\ValidationRule`.
- A rule checks one thing and has a name that says what it checks.
- Use a rule only from Form Requests, never from controllers or services.

```php
public function rules(): array
{
    return [
        'email' => ['required', 'email', new NotDisposableEmail()],
    ];
}
```

Prefer a built-in rule, a `Rule::` helper or a rule class over a
closure, so the rule can be reused and unit-tested.
