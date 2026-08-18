# Requirements

Verified against `zircote/swagger-php` v6.0.6 and `darkaonline/l5-swagger`
9.0.1, in a Laravel 11 app.

## 1. Composer package

- Require `php ^8.2`, `illuminate/contracts ^11.0|^12.0`,
  `zircote/swagger-php ^6.0`.
- Do not require `doctrine/annotations`. `zircote/swagger-php` never
  requires it either — `l5-swagger` adds it on its own.
- Do not require `swagger-api/swagger-ui` or any other UI package.
- Register the service provider through Laravel package auto-discovery
  (`extra.laravel.providers` in `composer.json`).

`DocBlockAnnotationFactory` (part of `zircote/swagger-php`) checks
`class_exists('Doctrine\Common\Annotations\DocParser')` and disables
itself when the class is missing. A consumer who wants the legacy
`@OA\Get(...)` docblock syntax can add `doctrine/annotations` on their
own. The wrapper package must not add it for them.

## 2. Service provider

The provider does three things:

1. Merges the package config.
2. Registers the generate command.
3. Registers the JSON/YAML routes, only when the config enables them.

Do not register routes unconditionally. `l5-swagger`'s own service
provider always loads its route file, even when a consumer wants no
live endpoint at all.

## 3. Config file

Keep the config to six keys.

- `paths.scan`: array of directories to scan for attributes. Example:
  `[app_path('Http/Controllers/Api')]`.
- `paths.routes`: array of route files to load before scanning, for
  example `[base_path('routes/api.php')]`. Empty by default. See
  section 8.
- `paths.output.json` and `paths.output.yaml`: absolute paths for the
  generated files. Default both to a path under `base_path()`, for
  example `base_path('docs/openapi/openapi.json')`. Do not default to
  `storage_path()`. Every one of the four tested approaches had to move
  the output out of `storage/` to get a file a team can commit and
  review.
- `info`: title, version, description. Use these only as a fallback.
  Read `#[OA\Info]` from scanned source first, when present.
- `servers`: a plain array of URL strings. Do not derive a server URL
  from `app.url` or a route prefix. `l5-swagger`'s automatic
  `api_domain`/`api_path` derivation doubled up with one app's own
  reverse-proxy path prefix and broke the exported spec. Let the
  consumer write the exact URL they want.
- `processors`: an array merged into `zircote/swagger-php`'s own
  processor pipeline (`scanOptions.processors`). A custom
  `#[MyAttribute]` needs a custom `Processor` to read it — see
  `zircote/swagger-php`'s own extension point. The wrapper package does
  not add attribute-specific code of its own. It only exposes the hook.
- `security.middleware`: a map of Laravel middleware name to security
  scheme name, for example `['auth:sanctum' => 'sanctum']`. Empty by
  default. See section 7.
- `routes`: `json.enabled`, `json.path`, `yaml.enabled`, `yaml.path`,
  and `middleware`. Mirrors `l5-swagger`'s pattern of a dedicated
  `enabled` switch next to the route path, rather than treating a
  null/empty path as "disabled". This keeps toggling a route and
  renaming its path two independent edits, so a consumer can leave a
  path configured (for documentation, or to re-enable later) while
  switching it off. Default both `enabled` flags to `false`. See
  section 5.

Do not add an `annotations` vs. `attributes` mode toggle. Attributes are
the only supported input.

Do not add a multi-document config (`l5-swagger`'s `documentations`
array, for serving several independent API surfaces from one app). Add
it only when a real app needs two versioned specs at once.

## 4. Commands

### `swagger-php:generate`

1. Call `(new \OpenApi\Generator)->generate($scanPaths)`.
2. Call `$openapi->saveAs($jsonPath)`.
3. Call `$openapi->saveAs($yamlPath)`.

`saveAs()` picks the format from the file extension. Do not call
`json_encode()` or `Symfony\Component\Yaml\Yaml::dump()` directly — the
method already produces both formats from one scan.

### `swagger-php:verify`

1. Generate into a temporary path.
2. Compare the result against the committed file.
3. Exit non-zero on a difference.

Use this command in CI, to catch a committed spec that has drifted
from the code that documents it. None of the four tested approaches
had this command. Build it once, here, instead of once per app.

Do not add `swagger-php:cache` or `swagger-php:clear` commands, unless
a consumer needs live per-request regeneration. No tested approach
needed it — every one served a pre-generated, committed file.

## 5. Routes

Add two routes, both optional and both off by default:

- `GET {config: routes.json.path}`, registered only when
  `routes.json.enabled` is `true`: read the committed JSON file and
  return it with `Content-Type: application/json`.
- `GET {config: routes.yaml.path}`, registered only when
  `routes.yaml.enabled` is `true`: read the committed YAML file and
  return it with `Content-Type: application/yaml`.

Gate registration on the `enabled` flag, not on whether `path` is set.
`l5-swagger` keeps its route path and its enable switch as separate
config concerns; follow the same split here so a consumer can hold a
path in config without exposing the route, and vice versa is never
possible by accident (an empty path with `enabled: true` is a
misconfiguration to fix, not a silent no-op).

Read the file from disk. Do not regenerate the spec on each request.

Apply `config('swagger-php.routes.middleware')` to both routes. Default
this array to `[]`. Do not hardcode an auth gate — a consumer adds one
through config, for their own auth setup.

Do not add a UI route. Do not vendor UI assets. If a consumer wants a
UI, point any external renderer at the JSON route through the
renderer's own config.

## 6. Attribute support

Support only PHP attributes: `#[OA\Info]`, `#[OA\Get]`, `#[OA\Post]`,
`#[OA\Parameter]`, `#[OA\Response]`, and so on, exactly as
`zircote/swagger-php` defines them.

Confirm plain PHPDoc descriptions still work above an attribute, with
no extra wrapper code. `zircote/swagger-php`'s own
`DocBlockDescriptions` and `AugmentParameters` processors already read
the docblock text and fill `summary`, `description`, and per-parameter
descriptions, when the attribute itself leaves them unset. This
needs no `doctrine/annotations` — it is plain text extraction, not
annotation parsing.

## 7. Security requirements from route middleware

Implemented in `ApplyRoutePaths::fillSecurity()`, alongside the path
derivation in section 8 — both run from the same route walk. A
consumer with fifty protected endpoints does not want to write
`#[OA\Security(...)]` fifty times, once per controller method. Derive
the `security` requirement for an operation from the middleware
already registered on its route, instead.

1. Skip an operation whose attribute already sets an explicit
   `security` (`Generator::UNDEFINED` check). An explicit value wins
   outright, same override rule as section 8, point 3.
2. Skip entirely when `security.middleware` is empty. This is the
   default — the feature is opt-in per consumer.
3. Read the full middleware stack with `$route->gatherMiddleware()`.
   This includes middleware from the route's own group, not only
   middleware listed on the route itself.
4. Match each middleware name against `security.middleware` two ways:
   first the exact string (`auth:sanctum`), then, when that misses,
   the part before the first `:` (`auth`). This lets one config entry
   cover every parameterized variant of a middleware alias.
5. Collect the matched scheme names, de-duplicated. Skip a middleware
   entry with no match on either form — do not fail generation and do
   not warn. Most apps carry middleware with no security meaning, for
   example a rate limiter or a locale setter.
6. Write each matched scheme as its own security requirement object:
   `security: [['bearerAuth' => []]]`, one object per scheme, not one
   object holding every scheme as separate keys. Two matched schemes
   produce two alternative objects (`zircote/swagger-php` treats array
   entries as alternatives, satisfied by any one), not a combined
   requirement to satisfy both at once.
7. Each scheme name written into `security` must have a matching
   `#[OA\SecurityScheme]` defined somewhere in the scanned source.
   This requirement does not generate `#[OA\SecurityScheme]`
   definitions. The consumer still writes one, same as any
   `zircote/swagger-php` app.

## 8. Path derivation from route definitions

Not yet verified against a real app — design only, pending
implementation.

An `#[OA\Get(path: '/pets/{id}', ...)]` attribute duplicates the path
already registered in `routes/api.php`
(`Route::get('/pets/{id}', [PetController::class, 'show'])`). The two
drift independently. Let the route registration be the single source
of truth for `path`, when a consumer opts in.

1. Load each file listed in `paths.routes` before scanning, so
   `Route::getRoutes()` is populated. Loading the route file directly
   is enough — this does not need a full HTTP kernel boot.
2. After the attribute scan, walk `Route::getRoutes()`. For each route
   whose action is `[SomeController::class, 'method']`, where
   `SomeController` was picked up by `paths.scan` and `method` carries
   an OA operation attribute (`#[OA\Get]`, `#[OA\Post]`, and so on)
   with `path` left as `Generator::UNDEFINED`, fill `path` from the
   route's URI.
3. An attribute that already sets an explicit `path` wins outright:
   skip steps 4 and 5 for that operation, and leave `path` untouched.
   Derivation only fills in what is missing — a spec written against
   v1.0.0, with every path hardcoded, keeps generating byte-for-byte
   the same output, and an explicit `path` stays valid even next to a
   route registered under a different method or duplicated across two
   URIs.
4. For an operation with no explicit `path`, take the HTTP method from
   the OA attribute class itself (`OA\Get` implies `GET`), never from
   the route. If the route registers a different method than the
   attribute declares — for example `Route::post(...)` pointing at a
   method carrying `#[OA\Get]` — fail generation with an explicit
   error naming the controller, method, and both methods. This is a
   mismatch for the consumer to fix, not a case to guess through.
5. For an operation with no explicit `path`, if the same controller
   action is reachable through more than one registered route, fail
   generation instead of guessing which one to use. The consumer
   resolves this by giving that operation's attribute an explicit
   `path` (which turns off derivation for that operation only, per
   point 3) or by removing the duplicate route.
6. Convert Laravel's optional route parameter syntax (`{id?}`) to a
   plain path parameter name (`{id}`) with `required: false`. Do not
   attempt to resolve route-model-binding types (`{pet}` bound to a
   `Pet` model) into a schema — that still needs an explicit
   `#[OA\Parameter(schema: ...)]`, same as today.
7. Do not load `routes/web.php` by default. `paths.routes` is opt-in,
   the same pattern as `paths.scan` — most apps document only their
   API surface, not their web routes.

## 9. Schema properties derived from a referenced class

Implemented in `DeriveSchemaProperties`, inserted into the pipeline
right alongside `ApplyRoutePaths`. A consumer writing
`#[OA\Schema]` on a plain response object — a dedicated class built to
represent one endpoint's response shape, not the Eloquent model itself
— does not want to also write `#[OA\Property]` once per field. The
class's own typed properties already say what the shape is.

1. Only a class-level `#[OA\Schema]` is a candidate: found via
   `Analysis::getAnnotationForSource($fqcn, OA\Schema::class)` for
   every class the scan picked up, the same lookup
   `zircote/swagger-php`'s own `AugmentRefs` uses to resolve a bare
   `ref: SomeClass::class` into `#/components/schemas/SomeClass`. A
   `Schema` value nested inside a `Property` or `Items` (an inline
   object shape, not its own class) is not a match.
2. Skip a schema whose `properties` is already non-empty — an
   explicit `#[OA\Property]` list, however partial, wins outright and
   turns off derivation entirely for that class. There's no per-field
   opt-out; mixing a hand-written field with derived ones isn't
   supported.
3. Reflect the class's own public, non-static properties — plain
   declared properties and constructor-promoted properties alike, in
   declaration order. A property with no declared type (or a union
   type) is still added by name, with no `type` — reflection has
   nothing to map. Skip a property inherited from a parent class
   (`ReflectionProperty::getDeclaringClass()` doesn't match) — a
   response object built by extending Laravel's `JsonResource`
   inherits `$resource`, `$with`, and `$additional` from the base
   class, none of which belong in the schema.
4. Map the declared type: `int`/`float`/`string`/`bool`/`array` to
   the matching OpenAPI `type`; anything implementing
   `\DateTimeInterface` (`\DateTime`, `\DateTimeImmutable`, Carbon's
   variants) to `type: string, format: date-time`; a backed enum to
   its backing type plus `enum` (case values); a non-backed enum to
   `type: string` plus `enum` (case names); a class that itself has a
   class-level `#[OA\Schema]` to a `$ref` of that schema; anything
   else to a bare `type: object`.
5. A nullable property type (`?string`, or a type explicitly allowing
   `null`) sets `nullable: true` on the derived property and excludes
   it from the schema's `required` list. Every other derived property
   is required — skip this only when `required` is already explicit
   on the schema.
6. A referenced class with no class-level `#[OA\Schema]` derives
   nothing — same opt-in-per-class rule as everything else in this
   package. Point 4's object fallback (not a broken `$ref`) is what a
   property typed to such a class gets instead.

## 10. Schema properties derived from an Eloquent Model

Implemented in `DeriveSchemaProperties::fillFromModel()`, a second
path alongside section 9's reflection-based one in the same
processor.

Section 9 reflects a class's own typed public properties. An Eloquent
Model has none of those for its database columns — attributes are
read through `__get`, and the closest thing to a declared shape is the
model's own `$casts`/`$fillable`/`$hidden` arrays. A consumer
documenting `#[OA\Schema]` directly on `ApiClient extends Model`
still should not have to write `#[OA\Property]` once per column by
hand. Extend `DeriveSchemaProperties` with a second path for this
case, gated the same opt-in way as section 9.

1. Trigger on a class-level `#[OA\Schema]` found on a class where
   `is_a($class, \Illuminate\Database\Eloquent\Model::class, true)` is
   true. Same `properties !== Generator::UNDEFINED` skip as section 9,
   point 2 — an explicit list still wins outright.
2. Read `$casts`, `$fillable`, and `$hidden` via
   `ReflectionClass::getDefaultProperties()`, not by instantiating the
   model. These are declared array literals on the class; the
   framework's own cast-merging (`Model::$casts` merged with a parent
   class's) is a runtime concern this section does not attempt to
   replicate — only the class's own declared array counts.
3. Build the property list as: the primary key
   (`$primaryKey`, default `'id'`), then `$fillable` in its declared
   order, then any `$casts` key not already in `$fillable`, then
   `created_at`/`updated_at` when `$timestamps` is `true` (default).
   Skip any name also present in `$hidden` — `toArray()` excludes
   those from the real response, so the schema must too. This order is
   arbitrary (a Model, unlike section 9's constructor-promoted class,
   has no single declaration site to take order from) but must stay
   deterministic — `swagger-php:verify` (section 4) diffs generated
   output byte-for-byte, and a shuffled property order on every run
   would make that check useless.
4. Map a `$casts` entry the same way section 9, point 4 maps a
   reflected type: `int`/`integer`, `float`/`double`/a `decimal:N`
   prefix, `string`, `bool`/`boolean`, `array`/`json`/`collection` to
   the matching OpenAPI `type`; `date`/`datetime`/`immutable_date`/
   `immutable_datetime`/`timestamp` to `type: string, format:
   date-time`; a value that is itself an enum class (backed or not) to
   the same enum handling section 9, point 4 already implements; a
   value naming a custom `Castable` class to a bare `type: object`,
   same fallback rule as section 9, point 4's final case. The primary
   key gets its type from `$keyType` (`'int'` default maps to
   `integer`, anything else to `string`) rather than from `$casts`,
   since a model rarely casts its own key column explicitly.
5. A name present only in `$fillable`, with no matching `$casts`
   entry, is added by name with no `type` — same "reflection has
   nothing to map" rule section 9, point 3 applies to an untyped
   property. Do not guess `string` as a default; an uncast integer
   column would then document wrong.
6. Do not set `required` on any Model-derived property, and do not
   populate the schema's `required` list from this path at all — this
   is the one deliberate divergence from section 9, point 5. A typed
   PHP property's nullability is a reflectable fact; a database
   column's nullability is not visible from the class at all (that
   lives in a migration, which this section does not read). Guessing
   "required" for a column that is actually nullable in the schema
   documents a stricter contract than the API delivers.
7. Skip `$appends` (accessor-backed virtual attributes) and every
   relation method (`hasMany`, `belongsTo`, and so on) entirely — ANY
   of them can legitimately appear in a real `toArray()` output, but
   neither has a reflectable type or, in the relation case, a
   reflectable presence at all (a relation only appears in output once
   `load()`/`with()` is called for that request). Document these with
   an explicit `#[OA\Property]`, same as any derivation gap elsewhere
   in this package.

## 11. JsonResource wrap detection

Implemented in `ApplyResourceWrapping`, inserted into the pipeline
alongside `ApplyRoutePaths` and `DeriveSchemaProperties`.

A response schema written by hand against a `JsonResource` (or derived
by section 9) describes the resource's own shape, flat. Laravel wraps
that shape in a top-level `data` key by default
(`JsonResource::$wrap = 'data'`), unless wrapping was turned off. A
schema that ignores this documents `{ "id": 1 }` for an endpoint that
actually returns `{ "data": { "id": 1 } }`. Detect the wrap instead of
requiring every consumer to nest a `data` property by hand.

1. Two independent switches control wrapping, and both must be
   checked: the resource class's own `public static $wrap` property
   (reflectable — a static property declaration, same as any other
   static analysis this package already does), and a process-wide
   default flipped by calling `JsonResource::withoutWrapping()`,
   typically once in a service provider's `boot()`. The second is a
   runtime method call, not a static declaration — it cannot be
   reflected off a class the way section 9's typed properties can.
2. `withoutWrapping()` sets a static flag on the base `JsonResource`
   class itself. Detecting it without executing the app's boot
   sequence means either booting the framework as far as
   `ServiceProvider::boot()` (heavier than the file-based route
   loading section 8 already does), or falling back to a source-level
   check. Chose the latter: grep every file under `paths.scan` for
   `::withoutWrapping()`, memoized once per generation run — no new
   config key. A source-level check is a heuristic, not a guarantee:
   the call could be conditional, or, as is typical for a call made
   from a service provider's `boot()`, live outside `paths.scan`
   entirely (that config path points at controllers, not providers).
   A consumer relying on this needs their provider included in
   `paths.scan` for the check to see it.
3. A resource class with its own `public static $wrap = null;`
   overrides the global default for that class specifically, same
   override precedence Laravel itself applies. Check this before
   falling back to the process-wide default from point 2.
4. When wrapping is in effect for a class carrying `#[OA\Schema]`, the
   derived (or hand-written) schema for that class's `$ref` target
   stays as-is — wrapping is an envelope concern that belongs on the
   response's top-level `JsonContent`, not on the resource's own
   schema. Nest the resource schema under a `data` property on the
   response schema instead of mutating the resource schema itself.
5. A `ResourceCollection` (or an anonymous resource collection built
   from `SomeResource::collection(...)`) wraps in `data` as a list,
   not a single object, and may also carry `links`/`meta` keys when
   the underlying collection is paginated. Detecting the paginated
   case is its own problem, out of scope for this section — see
   section 12's pagination entry.
6. A consumer who already writes the `data` envelope by hand (today's
   only option, since this feature does not exist yet) must not end
   up with it doubled once detection ships. Same override rule as
   sections 8 and 9: an explicit `properties` entry already covering
   `data` on the response's `JsonContent` wins outright, and turns off
   automatic wrapping for that operation only.

## 12. Out of scope

- Legacy `@OA\Get(...)` docblock-annotation support. Confirmed working
  in `zircote/swagger-php` v6 with `doctrine/annotations` installed —
  `@OA\Get(path: "...", @OA\Response(...))`, no `@OA\PathItem` wrapper
  needed — but excluded here on purpose. `zircote/swagger-php`'s own
  documentation states the `doctrine/annotations` library is on a path
  to deprecation.
- Automatic compensation for an app's own route-prefix rewriting. Treat
  this as an app-side concern. Document it, and require an explicit
  `servers` value instead of guessing one.
- Multi-document config, until a real app needs it.
- Deriving a request/response schema from route-model-binding types
  (section 8, point 6). Requires an explicit `#[OA\Parameter]`.
- Deriving array item types (section 9, point 4) — a `list<string>`
  or `array<int, Pet>` docblock/generic isn't reflectable at runtime.
  An `array`-typed property derives as `type: array` with no `items`.
  Giving that one field an explicit `items` shape means writing the
  whole class's properties explicitly (section 9, point 2 is
  all-or-nothing per class, not per field).
- Union-typed properties (section 9, point 3) beyond simple
  nullability (`?Type`). A genuine union (`int|string`) derives with
  no `type`.
- Deriving `required`/nullability for an Eloquent Model's columns
  (section 10, point 6). That fact lives in a migration, which this
  package does not read. Every Model-derived property is left out of
  `required` by design.
- Deriving `$appends` accessors or Eloquent relations as schema
  properties (section 10, point 7). Neither has a reflectable type;
  a relation is not even reliably present without `load()`/`with()`.
  Requires an explicit `#[OA\Property]`.
- Paginated `ResourceCollection` envelopes (section 11, point 5) —
  the `links`/`meta` keys Laravel adds around a paginated `data` list.
  Requires an explicit hand-written schema for now.
