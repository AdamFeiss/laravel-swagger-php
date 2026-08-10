<?php

namespace AdamFeiss\SwaggerPhp\Tests;

use AdamFeiss\SwaggerPhp\Console\GenerateCommand;
use AdamFeiss\SwaggerPhp\Tests\Fixtures\RouteDerived\BookController;

class RoutePathDerivationTest extends TestCase
{
    protected \Closure $additionalRoutes;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('swagger-php.paths.scan', [__DIR__.'/Fixtures/RouteDerived']);
    }

    protected function defineRoutes($router): void
    {
        if (isset($this->additionalRoutes)) {
            ($this->additionalRoutes)($router);
        }
    }

    public function test_it_fills_in_path_from_the_matching_route(): void
    {
        $this->additionalRoutes = function ($router) {
            $router->get('/books', [BookController::class, 'index']);
        };
        $this->refreshApplication();

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayHasKey('/books', $spec['paths']);
        $this->assertSame(
            'A list of books',
            $spec['paths']['/books']['get']['responses']['200']['description']
        );
    }

    public function test_it_leaves_an_explicit_path_untouched(): void
    {
        $this->additionalRoutes = function ($router) {
            $router->get('/books/other', [BookController::class, 'explicit']);
        };
        $this->refreshApplication();

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayHasKey('/books/explicit', $spec['paths']);
        $this->assertArrayNotHasKey('/books/other', $spec['paths']);
    }

    public function test_an_explicit_path_wins_even_over_a_mismatched_or_duplicated_route(): void
    {
        $this->additionalRoutes = function ($router) {
            // Wrong method and a duplicate registration — either one alone
            // would fail generation for a route-derived operation. Neither
            // matters here because the attribute already declares its path.
            $router->post('/books/other', [BookController::class, 'explicit']);
            $router->post('/books/yet-another', [BookController::class, 'explicit']);
        };
        $this->refreshApplication();

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertArrayHasKey('/books/explicit', $spec['paths']);
    }

    public function test_it_fails_when_the_route_method_does_not_match_the_attribute(): void
    {
        $this->additionalRoutes = function ($router) {
            $router->post('/books', [BookController::class, 'index']);
        };
        $this->refreshApplication();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/declares GET/');

        GenerateCommand::buildOpenApi();
    }

    public function test_it_fails_when_the_same_action_is_registered_under_two_routes(): void
    {
        $this->additionalRoutes = function ($router) {
            $router->get('/books', [BookController::class, 'index']);
            $router->get('/library', [BookController::class, 'index']);
        };
        $this->refreshApplication();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/more than one route/');

        GenerateCommand::buildOpenApi();
    }
}
