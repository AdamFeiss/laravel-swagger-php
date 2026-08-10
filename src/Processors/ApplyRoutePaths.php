<?php

namespace AdamFeiss\SwaggerPhp\Processors;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Generator;

/**
 * Fills in the `path` of an OA\Operation from the app's own route
 * definitions, when the attribute left it unset. Runs before
 * OpenApi\Processors\BuildPaths, which otherwise drops any operation
 * with no path.
 *
 * An operation with an explicit `path` is skipped entirely: the
 * attribute always wins, including over a route registered under a
 * different HTTP method or duplicated across multiple URIs.
 */
class ApplyRoutePaths
{
    public function __invoke(Analysis $analysis): void
    {
        foreach (config('swagger-php.paths.routes', []) as $routeFile) {
            require $routeFile;
        }

        $routesByAction = $this->routesByAction();

        foreach ($analysis->unmerged()->getAnnotationsOfType(OA\Operation::class) as $operation) {
            if (!empty($operation->path) && $operation->path !== Generator::UNDEFINED) {
                continue;
            }

            $action = $this->actionFor($operation);

            if ($action === null || !isset($routesByAction[$action])) {
                continue;
            }

            $route = $this->resolveRoute($action, $routesByAction[$action], $operation);

            $this->assertMethodMatches($action, $route, $operation);

            $operation->path = $this->normalizePath($route->uri());
        }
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
    protected function resolveRoute(string $action, array $candidates, OA\Operation $operation): RoutingRoute
    {
        $uris = array_unique(array_map(fn (RoutingRoute $route) => $route->uri(), $candidates));

        if (count($uris) > 1) {
            throw new \RuntimeException(
                "swagger-php: {$action} is registered under more than one route (".
                implode(', ', $uris).
                "). Give the #[OA\\{$this->annotationName($operation)}] attribute an explicit path, ".
                'or remove the duplicate route.'
            );
        }

        return $candidates[0];
    }

    protected function assertMethodMatches(string $action, RoutingRoute $route, OA\Operation $operation): void
    {
        $declared = strtoupper($operation->method);

        if (in_array($declared, $route->methods(), true)) {
            return;
        }

        throw new \RuntimeException(
            "swagger-php: {$action} is registered as [".implode(',', $route->methods())."] ".
            "but its #[OA\\{$this->annotationName($operation)}] attribute declares {$declared}."
        );
    }

    protected function annotationName(OA\Operation $operation): string
    {
        return (new \ReflectionClass($operation))->getShortName();
    }

    protected function normalizePath(string $uri): string
    {
        $path = '/'.ltrim($uri, '/');

        return preg_replace('/\{(\w+)\?\}/', '{$1}', $path);
    }
}
