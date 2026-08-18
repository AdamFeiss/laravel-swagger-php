<?php

namespace AdamFeiss\SwaggerPhp\Tests;

use AdamFeiss\SwaggerPhp\Console\GenerateCommand;
use AdamFeiss\SwaggerPhp\Tests\Fixtures\RouteDerived\BookController;
use AdamFeiss\SwaggerPhp\Tests\Fixtures\RouteParams\BookController as BookControllerWithParams;
use AdamFeiss\SwaggerPhp\Tests\Fixtures\Invokable\PingController;
use AdamFeiss\SwaggerPhp\Tests\Fixtures\Undocumented\StatusController;
use AdamFeiss\SwaggerPhp\Tests\Fixtures\BareResponse\StatusController as BareResponseStatusController;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route as RouteFacade;

class RoutePathDerivationTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('swagger-php.paths.scan', [__DIR__.'/Fixtures/RouteDerived']);
    }

    /**
     * Replace the router's route collection with hand-built routes, so a
     * test can assert on exactly the Route::getRoutes() state it cares
     * about, without going through real route-file registration.
     *
     * @param list<array{0: string, 1: string, 2: array, 3?: string}> $routes tuples of
     *     [method, uri, action, name?]. `action` is either the usual
     *     [Controller::class, 'method'] shorthand, or a pre-shaped action
     *     array ('uses' plus 'controller') for cases — like an invokable
     *     controller — where Laravel's own router normalizes the two keys
     *     differently and the shorthand can't express that. `name` is
     *     optional and maps to Route::name().
     */
    protected function fakeRoutes(array $routes): void
    {
        $collection = new RouteCollection();

        foreach ($routes as $tuple) {
            [$method, $uri, $action] = $tuple;
            $route = new Route([$method], $uri, $action);

            if (isset($tuple[3])) {
                $route->name($tuple[3]);
            }

            $collection->add($route);
        }

        RouteFacade::setRoutes($collection);
    }

    public function test_it_fills_in_path_from_the_matching_route(): void
    {
        $this->fakeRoutes([
            ['GET', '/books', [BookController::class, 'index']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayHasKey('/books', $spec['paths']);
        $this->assertSame(
            'A list of books',
            $spec['paths']['/books']['get']['responses']['200']['description']
        );
    }

    public function test_it_fills_in_path_for_an_invokable_controller(): void
    {
        // A dedicated scan directory: PingController's #[OA\Get] has no
        // path until derivation fills it in, and scanning it alongside
        // BookController in every other test here would leave it
        // unresolved (no matching fake route) and break them too.
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/Invokable']]);

        // Route::get('/ping', PingController::class) — Laravel's router
        // normalizes this so 'uses' gets '@__invoke' appended but
        // 'controller' does not. Reproduce that shape directly rather
        // than the [Controller::class, 'method'] shorthand, which
        // wouldn't exercise the mismatch.
        $this->fakeRoutes([
            ['GET', '/ping', [
                'uses' => PingController::class.'@__invoke',
                'controller' => PingController::class,
            ]],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayHasKey('/ping', $spec['paths']);
    }

    public function test_it_generates_a_stub_operation_for_a_route_with_no_attribute_at_all(): void
    {
        // routes/api.php is the source of truth for what endpoints exist —
        // an endpoint with zero #[OA\...] attributes still has to show up
        // in the spec, just undocumented.
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/Undocumented']]);

        $this->fakeRoutes([
            ['GET', '/status', [StatusController::class, 'show'], 'status.show'],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayHasKey('/status', $spec['paths']);
        $this->assertArrayHasKey('get', $spec['paths']['/status']);
        $this->assertSame('status.show', $spec['paths']['/status']['get']['operationId']);
    }

    public function test_it_leaves_an_explicit_path_untouched(): void
    {
        // The attribute's own #[OA\Get(path: '/books/explicit')] is ground
        // truth for this operation — wrong or not, it's never overridden.
        $this->fakeRoutes([
            ['GET', '/books/other', [BookController::class, 'explicit']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayHasKey('/books/explicit', $spec['paths']);
        $this->assertArrayNotHasKey('/books/other', $spec['paths']);
    }

    public function test_it_does_not_fail_when_the_attribute_declares_a_different_method_than_the_route(): void
    {
        // #[OA\Get(path: '/books/explicit')] on `explicit`, but the route
        // only answers to POST. No exception, and no override: the
        // attribute's GET operation stands as written, while the route's
        // real POST method gets its own (bare) operation alongside it.
        $this->fakeRoutes([
            ['POST', '/books/other', [BookController::class, 'explicit']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayHasKey('/books/explicit', $spec['paths']);
        $this->assertArrayHasKey('post', $spec['paths']['/books/other']);
    }

    public function test_it_fails_when_the_same_action_is_registered_under_two_routes(): void
    {
        $this->fakeRoutes([
            ['GET', '/books', [BookController::class, 'index']],
            ['GET', '/library', [BookController::class, 'index']],
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/more than one route/');

        GenerateCommand::buildOpenApi();
    }

    public function test_it_suffixes_operation_id_by_verb_when_two_verbs_share_a_route_name(): void
    {
        $this->fakeRoutes([
            ['PUT', '/books/{book}', [BookController::class, 'update'], 'books.update'],
            ['PATCH', '/books/{book}', [BookController::class, 'update'], 'books.update'],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertSame('books.update.put', $spec['paths']['/books/{book}']['put']['operationId']);
        $this->assertSame('books.update.patch', $spec['paths']['/books/{book}']['patch']['operationId']);
    }

    public function test_it_fills_in_operation_id_from_the_route_name(): void
    {
        $this->fakeRoutes([
            ['GET', '/books', [BookController::class, 'index'], 'books.index'],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertSame('books.index', $spec['paths']['/books']['get']['operationId']);
    }

    public function test_it_leaves_an_unnamed_route_to_swagger_phps_own_operation_id_default(): void
    {
        // No Route::name(), so nothing for fillOperationId() to use — this
        // falls through to zircote/swagger-php's own OperationId
        // processor, which hashes class+method into an md5 operationId.
        $this->fakeRoutes([
            ['GET', '/books', [BookController::class, 'index']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $spec['paths']['/books']['get']['operationId']);
    }

    public function test_it_fills_in_path_parameters_from_the_route_uri(): void
    {
        // A dedicated scan directory: 'show' and 'showDeclaredParam' each
        // leave the other unresolved (no matching fake route) in these
        // tests, and BuildPaths can't merge two unresolved @OA\Get from
        // the same class into one path — see BookController fixture.
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/RouteParams']]);

        $this->fakeRoutes([
            ['GET', '/books/{book}', [BookControllerWithParams::class, 'show']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertSame(
            [['name' => 'book', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
            $spec['paths']['/books/{book}']['get']['parameters']
        );
    }

    public function test_it_leaves_a_declared_path_parameter_untouched(): void
    {
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/RouteParams']]);

        $this->fakeRoutes([
            ['GET', '/books/{book}', [BookControllerWithParams::class, 'showDeclaredParam']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertSame(
            [[
                'name' => 'book',
                'in' => 'path',
                'description' => 'Explicit book param',
                'required' => true,
                'schema' => ['type' => 'integer'],
            ]],
            $spec['paths']['/books/{book}']['get']['parameters']
        );
    }

    public function test_it_infers_an_integer_type_from_a_route_where_constraint(): void
    {
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/RouteParams']]);

        $collection = new RouteCollection();
        $route = new Route(['GET'], '/books/{book}', [BookControllerWithParams::class, 'show']);
        $route->where('book', '[0-9]+');
        $collection->add($route);
        RouteFacade::setRoutes($collection);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertSame(
            'integer',
            $spec['paths']['/books/{book}']['get']['parameters'][0]['schema']['type']
        );
    }

    public function test_it_fills_in_default_tags_and_summary_for_an_undocumented_stub(): void
    {
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/Undocumented']]);

        $this->fakeRoutes([
            ['GET', '/status', [StatusController::class, 'show']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertSame(['Status'], $spec['paths']['/status']['get']['tags']);
        $this->assertSame('Show', $spec['paths']['/status']['get']['summary']);
    }

    public function test_it_maps_route_middleware_to_a_security_requirement(): void
    {
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/Undocumented']]);
        config(['swagger-php.security.middleware' => ['auth:sanctum' => 'sanctum']]);

        $collection = new RouteCollection();
        $route = new Route(['GET'], '/status', [StatusController::class, 'show']);
        $route->middleware('auth:sanctum');
        $collection->add($route);
        RouteFacade::setRoutes($collection);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertSame([['sanctum' => []]], $spec['paths']['/status']['get']['security']);
    }

    public function test_it_leaves_security_unset_without_a_configured_middleware_mapping(): void
    {
        // Off by default: no config('swagger-php.security.middleware')
        // entry means there's no scheme name to guess at.
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/Undocumented']]);

        $collection = new RouteCollection();
        $route = new Route(['GET'], '/status', [StatusController::class, 'show']);
        $route->middleware('auth:sanctum');
        $collection->add($route);
        RouteFacade::setRoutes($collection);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayNotHasKey('security', $spec['paths']['/status']['get']);
    }

    public function test_it_fills_in_responses_from_bare_response_attributes(): void
    {
        // Bare #[OA\Response(...)] directly on the method, no enclosing
        // #[OA\Get] — HTTP method and path still come from the route, same
        // as an entirely undocumented method.
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/BareResponse']]);

        $this->fakeRoutes([
            ['GET', '/status', [BareResponseStatusController::class, 'show'], 'status.show'],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $operation = $spec['paths']['/status']['get'];

        $this->assertSame('The service is up.', $operation['responses']['200']['description']);
        $this->assertSame(
            'string',
            $operation['responses']['200']['content']['application/json']['schema']['properties']['status']['type']
        );
        $this->assertSame('Something went wrong.', $operation['responses']['500']['description']);
        $this->assertSame('status.show', $operation['operationId']);
        $this->assertSame(['Status'], $operation['tags']);

        // A bare #[OA\Response] has no enclosing Operation attribute to
        // merge into, so swagger-php's own scan treats it as a shared
        // component (keyed oddly by status code) unless the claimed
        // original is removed from openapi->components->responses too.
        $this->assertArrayNotHasKey('responses', $spec['components'] ?? []);
    }

    public function test_it_fails_when_the_same_action_is_reachable_prefixed_and_unprefixed(): void
    {
        // Stands in for a real app where routes/api.php is already loaded
        // once, with its "/api" prefix, by the framework's own bootstrap —
        // and `paths.routes` then loads the same file a second time, raw.
        // Two different URIs for one action: fail loud, not silently wrong.
        $this->fakeRoutes([
            ['GET', '/api/books', [BookController::class, 'index']],
            ['GET', '/books', [BookController::class, 'index']],
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/more than one route/');

        GenerateCommand::buildOpenApi();
    }
}
