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

### 4. Generate the spec

```bash
php artisan swagger-php:generate
```

Commit the two output files. In CI, catch drift between the committed
spec and the code that documents it:

```bash
php artisan swagger-php:verify
```

### 5. (Optional) Serve the files over HTTP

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
