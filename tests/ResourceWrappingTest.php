<?php

namespace AdamFeiss\SwaggerPhp\Tests;

use AdamFeiss\SwaggerPhp\Console\GenerateCommand;
use AdamFeiss\SwaggerPhp\Tests\Fixtures\ResourceWrapping\ResourceController;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route as RouteFacade;

class ResourceWrappingTest extends TestCase
{
    protected function fakeRoutes(array $routes): void
    {
        $collection = new RouteCollection();

        foreach ($routes as [$method, $uri, $action]) {
            $collection->add(new Route([$method], $uri, $action));
        }

        RouteFacade::setRoutes($collection);
    }

    public function test_it_nests_a_referenced_resource_under_data_by_default(): void
    {
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/ResourceWrapping']]);

        $this->fakeRoutes([
            ['GET', '/me', [ResourceController::class, 'me']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);
        $schema = $spec['paths']['/me']['get']['responses']['200']['content']['application/json']['schema'];

        $this->assertArrayNotHasKey('$ref', $schema);
        $this->assertSame(
            '#/components/schemas/MeResource',
            $schema['properties']['data']['$ref']
        );

        $this->assertSame(
            'integer',
            $spec['components']['schemas']['MeResource']['properties']['id']['type']
        );
    }

    public function test_it_leaves_a_resource_unwrapped_when_the_class_itself_disables_wrapping(): void
    {
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/ResourceWrapping']]);

        $this->fakeRoutes([
            ['GET', '/unwrapped', [ResourceController::class, 'unwrapped']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);
        $schema = $spec['paths']['/unwrapped']['get']['responses']['200']['content']['application/json']['schema'];

        $this->assertSame('#/components/schemas/UnwrappedResource', $schema['$ref']);
    }

    public function test_it_leaves_a_resource_unwrapped_when_config_declares_wrapping_disabled(): void
    {
        // The withoutWrapping() call site (an app's service provider,
        // say) is never in `paths.scan` here — only the config flag
        // can tell the processor wrapping is off.
        config([
            'swagger-php.paths.scan' => [__DIR__.'/Fixtures/ResourceWrapping'],
            'swagger-php.wrapping.enabled' => false,
        ]);

        $this->fakeRoutes([
            ['GET', '/me', [ResourceController::class, 'me']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);
        $schema = $spec['paths']['/me']['get']['responses']['200']['content']['application/json']['schema'];

        $this->assertSame('#/components/schemas/MeResource', $schema['$ref']);
    }
}
