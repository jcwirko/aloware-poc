# Swagger (OpenAPI) documentation

Every endpoint is documented with L5 Swagger (`darkaonline/l5-swagger`, built
on `zircote/swagger-php` attributes). Creating or changing an endpoint is not
done until its specification is created or updated in the same change, so the
documentation never drifts from the code.

## Where specifications live

One class per endpoint, grouped by resource:

```text
app/Swagger/
├── OpenApi.php              # global API info, do not duplicate
└── V1/
    └── User/
        ├── IndexUserSwagger.php
        ├── ShowUserSwagger.php
        ├── StoreUserSwagger.php
        ├── UpdateUserSwagger.php
        └── DestroyUserSwagger.php
```

- Folder: `app/Swagger/V1/<Resource>` in singular PascalCase (`User`),
  namespace `App\Swagger\V1\<Resource>`.
- Class: `<ControllerMethod><Resource>Swagger`, matching the controller method
  it documents (`store` -> `StoreUserSwagger`).
- The class is a method attribute that extends the operation for its HTTP verb
  (`OA\Get`, `OA\Post`, `OA\Put`, `OA\Patch`, `OA\Delete`) and passes the whole
  specification to `parent::__construct()`.

## Applying it

Put the attribute on the controller method that serves the endpoint. The
controller holds no other OpenAPI attributes.

```php
use App\Swagger\V1\User\StoreUserSwagger;

#[StoreUserSwagger]
public function store(StoreUserRequest $request): JsonResponse
```

## What a specification must contain

- `path` exactly as registered in `routes/api.php` (including the `/api`
  and `/v1` prefixes and path parameters such as `/api/v1/users/{user}`), a unique
  `operationId` in camelCase prefixed with the version (`v1StoreUser`) and the resource
  `tags`.
- `parameters` for every path and query parameter.
- `requestBody` mirroring the Form Request: the same fields, types, `required`
  list and realistic `example` values. When a Form Request rule changes, update
  the specification.
- One `OA\Response` per status code the endpoint can return. The success body
  mirrors the API Resource (including the `data` wrapper). Document `422` with
  the validation error shape, and `404` / `401` / `403` when they apply.

## Example

```php
<?php

namespace App\Swagger\V1\User;

use OpenApi\Attributes as OA;

#[\Attribute(\Attribute::TARGET_METHOD)]
class StoreUserSwagger extends OA\Post
{
    public function __construct()
    {
        parent::__construct(
            path: '/api/v1/users',
            operationId: 'v1StoreUser',
            summary: 'Create a user',
            tags: ['User'],
            requestBody: new OA\RequestBody(
                required: true,
                content: new OA\JsonContent(
                    required: ['name', 'email', 'password'],
                    properties: [
                        new OA\Property(property: 'name', type: 'string', example: 'Jane Doe'),
                        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'jane@example.com'),
                        new OA\Property(property: 'password', type: 'string', example: 'secret-password'),
                    ],
                ),
            ),
            responses: [
                new OA\Response(
                    response: 201,
                    description: 'User created',
                    content: new OA\JsonContent(
                        properties: [
                            new OA\Property(
                                property: 'data',
                                properties: [
                                    new OA\Property(property: 'id', type: 'integer', example: 1),
                                    new OA\Property(property: 'name', type: 'string', example: 'Jane Doe'),
                                    new OA\Property(property: 'email', type: 'string', example: 'jane@example.com'),
                                ],
                                type: 'object',
                            ),
                        ],
                    ),
                ),
                new OA\Response(
                    response: 422,
                    description: 'Validation error',
                    content: new OA\JsonContent(
                        example: [
                            'message' => 'The email field is required.',
                            'errors' => ['email' => ['The email field is required.']],
                        ],
                    ),
                ),
            ],
        );
    }
}
```

## Generating and checking

- `make swagger` regenerates `storage/api-docs/api-docs.json`; it fails if an
  attribute is invalid, so run it after every change to a specification.
- In local, `L5_SWAGGER_GENERATE_ALWAYS=true` regenerates the docs on every
  visit to `http://localhost:8000/api/documentation`.
- Until the first endpoint is documented, generation fails with "Document needs
  at least one of paths, webhooks or components". That is expected.
- The generated files in `storage/api-docs/` are not committed; they are built
  from the attributes.
