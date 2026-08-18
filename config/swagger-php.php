<?php

return [

    /*
     * Where to scan for OpenAPI attributes, and where the generated
     * JSON/YAML files live.
     */
    'paths' => [
        'scan' => [
            app_path('Http/Controllers/Api'),
        ],

        /*
         * Route files to load before scanning. An #[OA\Get] attribute
         * that leaves `path` unset gets it filled in from the matching
         * Route::get(...) definition instead. Empty by default — most
         * apps already load these during normal boot, so this is only
         * needed when they are not.
         */
        'routes' => [
            // base_path('routes/api.php'),
        ],

        'output' => [
            'json' => base_path('docs/openapi/openapi.json'),
            'yaml' => base_path('docs/openapi/openapi.yaml'),
        ],
    ],

    /*
     * Fallback #[OA\Info] values, used only when the scanned source
     * has none of its own.
     */
    'info' => [
        'title' => config('app.name', 'Laravel'),
        'version' => '1.0.0',
        'description' => null,
    ],

    /*
     * Server URLs to embed in the generated spec, written out exactly
     * as they should appear. Not derived from app.url or a route prefix.
     */
    'servers' => [
        // 'https://api.example.com',
    ],

    /*
     * Whether a `JsonResource` referenced via `content: new
     * OA\JsonContent(ref: ...)` gets nested under a `data` key, matching
     * stock Laravel's default response wrapping. Set false if the app
     * calls `JsonResource::withoutWrapping()` — there's no reliable way
     * to detect that call automatically, since it can run from anywhere
     * (most often an app's service provider, never itself scanned).
     */
    'wrapping' => [
        'enabled' => true,
    ],

    /*
     * Extra processors merged into swagger-php's own scanOptions
     * processor pipeline, for reading custom attributes.
     */
    'processors' => [],

    /*
     * Maps route/controller middleware to OpenAPI security scheme
     * names, filling in an operation's `security` when its attribute
     * leaves it unset. Off by default — there's no scheme name to
     * guess at without one configured here.
     *
     * Matched first by the full middleware string, then by the part
     * before ':'. Scheme names must match a #[OA\SecurityScheme] this
     * package's own scan already picks up.
     */
    'security' => [
        'middleware' => [
            // 'auth:sanctum' => 'sanctum',
        ],
    ],

    /*
     * Optional routes that serve the already-generated spec files.
     * Both are off by default. `enabled` gates registration; `path`
     * is kept separately so it can stay configured while disabled.
     */
    'routes' => [
        'json' => [
            'enabled' => false,
            'path' => '/api-docs.json',
        ],
        'yaml' => [
            'enabled' => false,
            'path' => '/api-docs.yaml',
        ],
        'middleware' => [],
    ],

];
