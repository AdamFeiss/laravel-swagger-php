# laravel-swagger-php

A lean Laravel wrapper around [`zircote/swagger-php`](https://github.com/zircote/swagger-php) v6.

## Goal

`darkaonline/l5-swagger` wraps `zircote/swagger-php` for Laravel. It also
pulls in `doctrine/annotations` and `swagger-api/swagger-ui`. Neither
dependency is required for PHP-attribute-based documentation.

This package aims for the same job with a smaller footprint:

- No `doctrine/annotations`. Attributes (`#[OA\Get]`, `#[OA\Parameter]`, ...)
  are the only supported input.
- No bundled UI. A consumer can point any external renderer (Swagger UI,
  Stoplight Elements, Scalar) at the generated JSON route.
- One command generates both JSON and YAML from the same scan. `swagger-php`
  already does this natively through `OpenApi::saveAs()`.

## Background

These requirements come from an investigation into four approaches for one
Laravel app's OpenAPI spec: `l5-swagger`, `dedoc/scramble`,
`knuckleswtf/scribe`, and `zircote/swagger-php` used directly. The direct
approach needed about 15 lines of custom code and added exactly one
dependency. It confirmed `doctrine/annotations` is never a dependency of
`swagger-php` itself — `l5-swagger` adds it separately, and it stays disabled
automatically when the package is absent.

See [REQUIREMENTS.md](REQUIREMENTS.md) for the full requirements list.
