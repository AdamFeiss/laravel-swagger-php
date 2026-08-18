<?php

namespace AdamFeiss\SwaggerPhp\Processors;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Attributes\Response as ResponseAttribute;
use OpenApi\Context;
use OpenApi\Generator;

/**
 * routes/api.php is the source of truth for what endpoints exist — even
 * a controller method with no #[OA\...] attribute at all still produces
 * an (undocumented) endpoint in the spec. But an attribute, wherever it
 * does say something, is ground truth for that operation and is never
 * second-guessed against the route: a path, operationId, or parameter
 * the attribute already declares stands as written, wrong or not. Route
 * data only fills in what the attribute left unset.
 *
 * An attribute of a type the route doesn't actually answer to (a
 * #[OA\Post] on a route only ever registered as GET) is left alone
 * entirely — no route data flows into it — while the route's real
 * method still gets its own operation, bare if nothing documents it.
 *
 * A method can document that bare operation's responses without
 * redeclaring its HTTP method: one or more bare #[OA\Response(...)]
 * attributes directly on the method, no enclosing #[OA\Get]/etc, are
 * read via reflection (swagger-php's own scan never sees them without
 * a parent Operation attribute) and applied as that operation's
 * `responses`.
 *
 * The one thing that still fails loudly is the route side contradicting
 * itself: the same controller action reachable through two different
 * URIs, which leaves no single path to derive for whichever operation
 * — attribute-based or synthesized — actually needs one from the route.
 *
 * Beyond `path`, also fills in (all gap-fill only, same rule as above):
 * - `operationId` from Route::name()
 * - path parameters from `{param}` segments, typed from a matching
 *   Route::where() constraint when there is one
 * - `security` from route/controller middleware, via
 *   config('swagger-php.security.middleware')
 * - `tags` from the controller's short name
 * - `summary` from the humanized method name
 *
 * Runs before OpenApi\Processors\BuildPaths, which otherwise drops any
 * operation with no path.
 */
class ApplyRoutePaths
{
    /**
     * @var array<string, array{method: string, operation: OA\Operation}>
     *     route name => the first operation that claimed it as an
     *     operationId this run (plus its http method), so a second verb
     *     sharing the same named route can be caught and both operations
     *     disambiguated by verb instead of silently duplicating
     */
    protected array $claimedOperationIds = [];

    public function __invoke(Analysis $analysis): void
    {
        $this->claimedOperationIds = [];

        foreach (config('swagger-php.paths.routes', []) as $routeFile) {
            require $routeFile;
        }

        $routesByAction = $this->routesByAction();
        $seen = $this->deriveExistingOperations($analysis, $routesByAction);

        foreach ($routesByAction as $action => $candidates) {
            foreach ($this->httpMethods($candidates) as $httpMethod) {
                if (isset($seen[$action][$httpMethod])) {
                    continue;
                }

                $route = $this->resolveRoute($action, $candidates);
                $operation = $this->newOperation($analysis, $httpMethod, $action);

                if ($operation === null) {
                    continue;
                }

                $operation->path = $this->normalizePath($route->uri());

                $this->fillOperationId($operation, $route);
                $this->fillPathParameters($operation, $operation->path, $route);
                $this->fillSecurity($operation, $route);
                $this->fillTags($operation, $action);
                $this->fillSummary($operation, $action);
            }
        }
    }

    /**
     * @param array<string, list<RoutingRoute>> $routesByAction
     *
     * @return array<string, array<string, true>> action => set of http
     *     methods already covered by an attribute-based operation, so the
     *     stub pass in __invoke() knows not to duplicate them
     */
    protected function deriveExistingOperations(Analysis $analysis, array $routesByAction): array
    {
        $seen = [];

        foreach ($analysis->unmerged()->getAnnotationsOfType(OA\Operation::class) as $operation) {
            $action = $this->actionFor($operation);

            if ($action === null || !isset($routesByAction[$action])) {
                continue;
            }

            $candidates = $routesByAction[$action];

            if (!in_array($operation->method, $this->httpMethods($candidates), true)) {
                continue;
            }

            $seen[$action][$operation->method] = true;

            if (!empty($operation->path) && $operation->path !== Generator::UNDEFINED) {
                // The attribute's own path is ground truth for this
                // operation — only opportunistically fill what it left
                // unset, and only from a route we can resolve without
                // ambiguity (a duplicate route doesn't matter here, since
                // path isn't being derived from it).
                $route = $this->uniqueRoute($candidates);
            } else {
                $route = $this->resolveRoute($action, $candidates);
                $operation->path = $this->normalizePath($route->uri());
            }

            if ($route !== null) {
                $this->fillOperationId($operation, $route);
                $this->fillSecurity($operation, $route);
            }

            $this->fillPathParameters($operation, $operation->path, $route);
            $this->fillTags($operation, $action);
            $this->fillSummary($operation, $action);
        }

        return $seen;
    }

    /**
     * @return array<string, list<RoutingRoute>>
     */
    protected function routesByAction(): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            // Not getActionName(): for an invokable controller registered as
            // Route::get('/uri', SomeController::class), that reads the
            // 'controller' action key, which Laravel leaves as the bare
            // class name — no '@__invoke'. 'uses' gets that suffix instead,
            // and matches for every action syntax, so it's the one that
            // actually lines up with an attribute's _context->method.
            $action = $route->getAction('uses');

            if (!is_string($action) || !str_contains($action, '@')) {
                continue;
            }

            $routes[$action][] = $route;
        }

        return $routes;
    }

    protected function actionFor(OA\Operation $operation): ?string
    {
        $context = $operation->_context;
        $method = $context->method ?? null;
        $class = $context->class ?? null;

        if ($method === null || $class === null) {
            return null;
        }

        return ltrim($context->fullyQualifiedName($class), '\\').'@'.$method;
    }

    /**
     * @param list<RoutingRoute> $candidates
     */
    protected function resolveRoute(string $action, array $candidates): RoutingRoute
    {
        $uris = array_unique(array_map(fn (RoutingRoute $route) => $route->uri(), $candidates));

        if (count($uris) > 1) {
            throw new \RuntimeException(
                "swagger-php: {$action} is registered under more than one route (".
                implode(', ', $uris).
                "). Give it an explicit path via its #[OA\\...] attribute, ".
                'or remove the duplicate route.'
            );
        }

        return $candidates[0];
    }

    /**
     * Same as resolveRoute(), but returns null instead of throwing when the
     * action is ambiguous — for callers that only want to opportunistically
     * pull route data (like operationId) for an operation whose path isn't
     * being derived from the route anyway.
     *
     * @param list<RoutingRoute> $candidates
     */
    protected function uniqueRoute(array $candidates): ?RoutingRoute
    {
        $uris = array_unique(array_map(fn (RoutingRoute $route) => $route->uri(), $candidates));

        return count($uris) === 1 ? $candidates[0] : null;
    }

    /**
     * @param list<RoutingRoute> $candidates
     *
     * @return list<string> lowercased HTTP methods, minus the 'head' Laravel
     *     pairs onto every GET route automatically
     */
    protected function httpMethods(array $candidates): array
    {
        $methods = [];

        foreach ($candidates as $route) {
            foreach ($route->methods() as $method) {
                $methods[strtolower($method)] = true;
            }
        }

        unset($methods['head']);

        return array_keys($methods) ?: ['head'];
    }

    protected function newOperation(Analysis $analysis, string $httpMethod, string $action): ?OA\Operation
    {
        $operationClass = 'OpenApi\\Annotations\\'.ucfirst($httpMethod);

        if (!is_a($operationClass, OA\Operation::class, allow_string: true)) {
            return null;
        }

        [$class, $method] = explode('@', $action, 2);

        // Analysis::addClassDefinition() keys $analysis->classes with the
        // leading backslash Context::fullyQualifiedName() returns; $action
        // (built via routesByAction()/actionFor()'s own ltrim) never has one.
        $methodContext = $analysis->classes['\\'.$class]['methods'][$method] ?? null;

        if (!$methodContext instanceof Context) {
            return null;
        }

        $context = new Context(['generated' => true], $methodContext);

        $operation = new $operationClass(['_context' => $context]);

        $this->fillBareResponses($analysis, $operation, $methodContext);

        $analysis->addAnnotation($operation, $context);

        return $operation;
    }

    /**
     * One or more bare #[OA\Response(...)] attributes directly on the
     * method — no enclosing #[OA\Get]/etc — become this operation's
     * `responses`. swagger-php's own scan already discovered them too,
     * as parent-less annotations (there's no Operation attribute for
     * them to merge into) — left alone, MergeIntoComponents mistakes
     * them for shared response components. This reads its own copies
     * via reflection for `$operation`, then removes the originals now
     * that they're claimed.
     *
     * Constructing them here means missing the one thing swagger-php's
     * own AttributeAnnotationFactory does first: point Generator::$context
     * at the method's Context before calling newInstance(). Without it, a
     * nested value like `content: new OA\JsonContent(...)` never links
     * back to its Response — Context::nested() re-parents a child only
     * when the child's _context is *identical* (===) to the parent's, and
     * that identity only happens when both were constructed while
     * Generator::$context held the same shared instance.
     */
    protected function fillBareResponses(Analysis $analysis, OA\Operation $operation, Context $methodContext): void
    {
        $reflector = $methodContext->reflector ?? null;

        if (!$reflector instanceof \ReflectionMethod) {
            return;
        }

        $attributes = $reflector->getAttributes(ResponseAttribute::class);

        if ($attributes === []) {
            return;
        }

        Generator::$context = $methodContext;

        try {
            $operation->responses = array_map(
                fn (\ReflectionAttribute $attribute) => $attribute->newInstance(),
                $attributes
            );
        } finally {
            Generator::$context = null;
        }

        $this->removeStrayResponses($analysis, $methodContext);
    }

    /**
     * MergeIntoComponents runs long before this processor and already
     * merged every parent-less top-level annotation — including these
     * same bare #[OA\Response] — into openapi->components->responses,
     * keyed oddly by status code. Now that they're claimed by an
     * operation, both the source annotations and that component-table
     * copy need removing; the latter isn't undone just by removing the
     * former; the merge already happened.
     */
    protected function removeStrayResponses(Analysis $analysis, Context $methodContext): void
    {
        if (!$methodContext->is('annotations')) {
            return;
        }

        $stray = array_values(array_filter(
            $methodContext->annotations,
            fn ($annotation) => $annotation instanceof OA\Response
        ));

        if ($stray === []) {
            return;
        }

        foreach ($stray as $annotation) {
            $analysis->annotations->offsetUnset($annotation);
        }

        $components = $analysis->openapi->components ?? null;

        if ($components instanceof OA\Components && $components->responses !== Generator::UNDEFINED) {
            $filtered = array_values(array_filter(
                $components->responses,
                fn ($response) => !in_array($response, $stray, true)
            ));

            $components->responses = $filtered === [] ? Generator::UNDEFINED : $filtered;
        }
    }

    protected function normalizePath(string $uri): string
    {
        $path = '/'.ltrim($uri, '/');

        return preg_replace('/\{(\w+)\?\}/', '{$1}', $path);
    }

    /**
     * A named route (Route::name('books.show')) makes a good default
     * operationId: stable, unique across the app, and free. Only fills
     * it in when the attribute (or the synthesized operation) left it
     * unset — an explicit operationId always wins.
     *
     * A route registered under two verbs (Route::match(['put', 'patch'],
     * ...)->name(...), or apiResource()->only(['update'])) shares that
     * one name across both operations, which would otherwise silently
     * produce two operations with the same operationId — invalid per the
     * OpenAPI spec. Only disambiguate on an actual clash: the verb
     * claiming the name first keeps it bare until a second verb shows up,
     * at which point both get their verb appended (`update.put`,
     * `update.patch`) so neither reads as more "canonical" than the
     * other.
     */
    protected function fillOperationId(OA\Operation $operation, RoutingRoute $route): void
    {
        if ($operation->operationId !== Generator::UNDEFINED) {
            return;
        }

        $name = $route->getName();

        if ($name === null) {
            return;
        }

        $claim = $this->claimedOperationIds[$name] ?? null;

        if ($claim === null) {
            $this->claimedOperationIds[$name] = ['method' => $operation->method, 'operation' => $operation];
            $operation->operationId = $name;

            return;
        }

        if ($claim['method'] === $operation->method) {
            return;
        }

        if ($claim['operation']->operationId === $name) {
            $claim['operation']->operationId = "{$name}.{$claim['method']}";
        }

        $operation->operationId = "{$name}.{$operation->method}";
    }

    /**
     * Every `{param}` segment in the route path becomes a required
     * `in: path` parameter, unless the attribute already declares one
     * of that name — an explicit parameter (with its own description or
     * schema) always wins. Its schema type is inferred from a matching
     * `Route::where()` constraint, when there is one and `$route` is
     * known (a duplicate/ambiguous route leaves it null).
     */
    protected function fillPathParameters(OA\Operation $operation, string $path, ?RoutingRoute $route): void
    {
        preg_match_all('/\{(\w+)\}/', $path, $matches);

        if (empty($matches[1])) {
            return;
        }

        $parameters = $operation->parameters === Generator::UNDEFINED ? [] : $operation->parameters;

        $declared = [];
        foreach ($parameters as $parameter) {
            if ($parameter instanceof OA\Parameter && $parameter->in === 'path') {
                $declared[$parameter->name] = true;
            }
        }

        foreach ($matches[1] as $name) {
            if (isset($declared[$name])) {
                continue;
            }

            $parameters[] = new OA\Parameter([
                'name' => $name,
                'in' => 'path',
                'required' => true,
                'schema' => new OA\Schema(['type' => $this->inferParameterType($route?->wheres[$name] ?? null)]),
            ]);
        }

        $operation->parameters = $parameters;
    }

    /**
     * A `Route::where('id', '[0-9]+')` (or `\d+`) style constraint is a
     * decent signal that the parameter is numeric — anything else falls
     * back to the safe default of 'string'.
     */
    protected function inferParameterType(?string $pattern): string
    {
        if ($pattern !== null && preg_match('/^(\\\\d|\[0-9\])[0-9+*{},]*$/', $pattern) === 1) {
            return 'integer';
        }

        return 'string';
    }

    /**
     * Maps route middleware onto OpenAPI security requirements via
     * config('swagger-php.security.middleware'), e.g.
     * ['auth:sanctum' => 'sanctum']. Off by default — an unconfigured
     * app has no security scheme names to guess at. Only fills it in
     * when the attribute left `security` unset.
     */
    protected function fillSecurity(OA\Operation $operation, RoutingRoute $route): void
    {
        if ($operation->security !== Generator::UNDEFINED) {
            return;
        }

        $map = config('swagger-php.security.middleware', []);

        if ($map === []) {
            return;
        }

        $schemes = [];

        foreach ($route->gatherMiddleware() as $middleware) {
            $scheme = $map[$middleware] ?? $map[strtok($middleware, ':')] ?? null;

            if ($scheme !== null) {
                $schemes[$scheme] = true;
            }
        }

        if ($schemes !== []) {
            $operation->security = array_map(fn (string $scheme) => [$scheme => []], array_keys($schemes));
        }
    }

    /**
     * The controller's short name, minus a trailing 'Controller', makes
     * a reasonable default tag for grouping operations in Swagger UI —
     * only used when the attribute left `tags` unset.
     */
    protected function fillTags(OA\Operation $operation, string $action): void
    {
        if ($operation->tags !== Generator::UNDEFINED) {
            return;
        }

        [$class] = explode('@', $action, 2);

        $tag = preg_replace('/Controller$/', '', class_basename($class));

        if ($tag !== '') {
            $operation->tags = [$tag];
        }
    }

    /**
     * The controller method name, humanized, makes a reasonable default
     * summary for an otherwise-undocumented operation — only used when
     * the attribute left `summary` unset.
     */
    protected function fillSummary(OA\Operation $operation, string $action): void
    {
        if ($operation->summary !== Generator::UNDEFINED) {
            return;
        }

        [, $method] = explode('@', $action, 2);

        $operation->summary = $this->humanize($method);
    }

    protected function humanize(string $identifier): string
    {
        $words = preg_split('/(?=[A-Z])|_/', $identifier);
        $words = array_filter(array_map('strtolower', $words), fn (string $word) => $word !== '');

        return ucfirst(implode(' ', $words));
    }
}
