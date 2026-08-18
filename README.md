# laravel-swagger-php

A lean Laravel wrapper around [`zircote/swagger-php`](https://github.com/zircote/swagger-php) v6.

## Goal

Generate an OpenAPI spec from PHP attributes, with no extra weight:

- No `doctrine/annotations`. Attributes (`#[OA\Get]`, `#[OA\Parameter]`, ...)
  are the only supported input.
- No bundled UI. A consumer can point any external renderer (Swagger UI,
  Stoplight Elements, Scalar) at the generated JSON route.
- One command generates both JSON and YAML from the same scan. `swagger-php`
  already does this natively through `OpenApi::saveAs()`.

## Usage

### 1. Write attributes on your controllers

```php
<?php

namespace App\Http\Controllers\Api;

use OpenApi\Attributes as OA;

#[OA\Info(title: 'Pet Store API', version: '1.0.0')]
class PetController
{
    #[OA\Get(
        path: '/api/pets/{id}',
        summary: 'Fetch a single pet',
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'A pet',
                content: new OA\JsonContent(ref: '#/components/schemas/Pet'),
            ),
            new OA\Response(response: 404, description: 'Pet not found'),
        ],
    )]
    public function show(int $id)
    {
        // ...
    }

    #[OA\Post(
        path: '/api/pets',
        summary: 'Create a pet',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/Pet'),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Pet created'),
        ],
    )]
    public function store()
    {
        // ...
    }
}
```

A plain PHPDoc block above an attribute still fills in `summary` and
`description`, with no extra wrapper code:

```php
/**
 * Fetch a single pet by its id.
 */
#[OA\Get(path: '/api/pets/{id}', responses: [new OA\Response(response: 200, description: 'A pet')])]
public function show(int $id)
{
    // ...
}
```

Model schemas go on plain classes or DTOs:

```php
#[OA\Schema(schema: 'Pet', required: ['id', 'name'])]
class Pet
{
    #[OA\Property(type: 'integer')]
    public int $id;

    #[OA\Property(type: 'string')]
    public string $name;
}
```

### 2. Point the config at your controllers

```php
// config/swagger-php.php
'paths' => [
    'scan' => [app_path('Http/Controllers/Api')],
    'output' => [
        'json' => base_path('docs/openapi/openapi.json'),
        'yaml' => base_path('docs/openapi/openapi.yaml'),
    ],
],
```

### 3. (Optional) Infer paths from routes/api.php

Skip `path` on an `#[OA\Get]`/`#[OA\Post]`/etc. attribute and it gets
filled in from the matching `Route::get(...)` definition instead, so
the route file stays the one place the path is written:

```php
// routes/api.php
Route::get('/pets/{id}', [PetController::class, 'show']);
```

```php
#[OA\Get(
    parameters: [/* ... */],
    responses: [/* ... */],
)]
public function show(int $id) { /* ... */ }
```

List the route files to load before scanning:

```php
// config/swagger-php.php
'paths' => [
    'routes' => [base_path('routes/api.php')],
],
```

An explicit `path` on the attribute always wins. Set it, and route
analysis is skipped for that operation entirely — a route registered
under a different method, or duplicated across two URIs, is ignored
rather than reported as a conflict:

```php
#[OA\Get(
    path: '/pets/{id}',   // read as-is; the matching route is never checked
    responses: [/* ... */],
)]
public function show(int $id) { /* ... */ }
```

Generation fails only for an operation with *no* `path`: when its
controller action is registered under more than one route, or when
the route's HTTP method disagrees with the attribute's.

A named route also fills in `operationId`. The same opt-out rule
applies: an explicit `operationId` on the attribute always wins.

```php
// routes/api.php
Route::apiResource('invoice-documents', InvoiceDocumentController::class)
    ->only(['update']); // one named route, answers to both PUT and PATCH
```

```php
#[OA\Patch(responses: [/* ... */])]
public function update(int $id) { /* ... */ }
```

The route above answers to both PUT and PATCH under one name,
`invoice-documents.update`. Both operations would auto-fill to the same
`operationId`. The generator disambiguates only this case: it appends
the verb to each name instead. The PUT operation gets
`invoice-documents.update.put`. The PATCH operation gets
`invoice-documents.update.patch`. This avoids an invalid spec with a
duplicate `operationId`.

### 4. (Optional) Derive security requirements from route middleware

Map a middleware name to a security scheme name in config:

```php
// config/swagger-php.php
'security' => [
    'middleware' => ['auth:sanctum' => 'sanctum'],
],
```

Leave `security` unset on an attribute whose route carries that
middleware:

```php
// routes/api.php
Route::middleware('auth:sanctum')->get('/status', [StatusController::class, 'show']);
```

```php
#[OA\Get(
    responses: [
        new OA\Response(response: 200, description: 'The service is up.'),
    ],
)]
public function show() { /* ... */ }
```

A matching `#[OA\SecurityScheme(securityScheme: 'sanctum', ...)]` still
needs to be defined somewhere in the scanned source — this feature
only fills in *where* a scheme applies, not the scheme itself. Output:

```json
{
    "get": {
        "responses": {
            "200": {
                "description": "The service is up."
            }
        },
        "security": [
            {
                "sanctum": []
            }
        ]
    }
}
```

An attribute that already sets `security` explicitly is left alone.

### 5. (Optional) Derive schema properties from a referenced class

Skip `#[OA\Property]` on a plain response object or a Laravel Resource
— its own typed properties already say what the shape is:

```php
#[OA\Schema]
class MeResource extends JsonResource
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly ?string $name,
    ) {
    }
}
```

```php
#[OA\Response(
    response: 200,
    description: 'The authenticated API client.',
    content: new OA\JsonContent(ref: MeResource::class),
)]
```

Output:

```json
{
    "MeResource": {
        "required": [
            "id",
            "email"
        ],
        "properties": {
            "id": {
                "type": "integer"
            },
            "email": {
                "type": "string"
            },
            "name": {
                "type": "string",
                "nullable": true
            }
        }
    }
}
```

A property typed to a class that itself carries `#[OA\Schema]` derives
as a `$ref` instead of `type: object`; a nullable property (`?string`)
is dropped from `required` instead. A schema with its own explicit
`properties` — however partial — is left untouched entirely.

### 6. (Optional) Derive schema properties from an Eloquent Model

A Model has no typed public properties to reflect — its shape lives in
`$casts`/`$fillable`/`$hidden` instead:

```php
#[OA\Schema]
class ApiClient extends Model
{
    protected $fillable = ['name', 'secret'];

    protected $hidden = ['secret'];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
        'role' => ApiClientRole::class, // a backed enum
    ];
}
```

```php
#[OA\Response(
    response: 200,
    description: 'The authenticated API client.',
    content: new OA\JsonContent(ref: ApiClient::class),
)]
```

Output:

```json
{
    "ApiClient": {
        "properties": {
            "id": {
                "type": "integer"
            },
            "name": [],
            "is_active": {
                "type": "boolean"
            },
            "settings": {
                "type": "array"
            },
            "role": {
                "type": "string",
                "enum": [
                    "admin",
                    "member"
                ]
            },
            "created_at": {
                "type": "string",
                "format": "date-time"
            },
            "updated_at": {
                "type": "string",
                "format": "date-time"
            }
        }
    }
}
```

Property order: the primary key, then `$fillable`, then any remaining
`$casts` key, then `created_at`/`updated_at` (when `$timestamps` is
`true`). `secret` is fillable but also hidden, so it's dropped
entirely. `name` has no cast, so it derives with no `type` at all —
reflection has nothing to map, and guessing `string` would document a
type an uncast column doesn't actually guarantee. There is no
`required` list here at all: a column's nullability lives in a
migration, which this package never reads, so it's never guessed.

### 7. (Optional) Nest a referenced resource under `data`

Stock Laravel wraps a `JsonResource` response in a top-level `data` key
by default. A `content: new OA\JsonContent(ref: ...)` documents the
resource's own shape, flat — this package nests it under `data` to
match, unless the resource itself opts out:

```php
class UnwrappedResource extends JsonResource
{
    public static $wrap = null; // this resource specifically, never wrapped
}
```

An app that calls `JsonResource::withoutWrapping()` globally (typically
in a service provider's `boot()`) has no wrapping at all, for every
resource — there's no reliable way to detect that call automatically,
since it can run from anywhere. Say so in config instead:

```php
// config/swagger-php.php
'wrapping' => [
    'enabled' => false,
],
```

### 8. Generate the spec

```bash
php artisan swagger-php:generate
```

Commit the two output files. In CI, catch drift between the committed
spec and the code that documents it:

```bash
php artisan swagger-php:verify
```

### 9. (Optional) Serve the files over HTTP

```php
// config/swagger-php.php
'routes' => [
    'json' => ['enabled' => true, 'path' => '/api-docs.json'],
    'yaml' => ['enabled' => true, 'path' => '/api-docs.yaml'],
    'middleware' => ['auth'],
],
```

Point any external renderer (Swagger UI, Stoplight Elements, Scalar) at
the JSON route.

## Background

These requirements come from an investigation into four approaches for one
Laravel app's OpenAPI spec. The direct approach — `zircote/swagger-php` used
on its own — needed about 15 lines of custom code and added exactly one
dependency. It confirmed `doctrine/annotations` is never a dependency of
`swagger-php` itself, and stays disabled automatically when the package is
absent.

See [REQUIREMENTS.md](REQUIREMENTS.md) for the full requirements list.

## License

MIT. See [LICENSE](LICENSE).
