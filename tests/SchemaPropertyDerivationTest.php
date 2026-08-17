<?php

namespace AdamFeiss\SwaggerPhp\Tests;

use AdamFeiss\SwaggerPhp\Console\GenerateCommand;
use AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation\StatusController;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route as RouteFacade;

class SchemaPropertyDerivationTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('swagger-php.paths.scan', [__DIR__.'/Fixtures/SchemaDerivation']);
    }

    protected function fakeRoutes(array $routes): void
    {
        $collection = new RouteCollection();

        foreach ($routes as [$method, $uri, $action]) {
            $collection->add(new Route([$method], $uri, $action));
        }

        RouteFacade::setRoutes($collection);
    }

    public function test_it_derives_properties_from_the_referenced_class(): void
    {
        $this->fakeRoutes([
            ['GET', '/status', [StatusController::class, 'show']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $properties = $spec['components']['schemas']['StatusResponse']['properties'];

        $this->assertSame('integer', $properties['id']['type']);
        $this->assertSame('string', $properties['status']['type']);
        $this->assertSame('boolean', $properties['healthy']['type']);
        $this->assertSame('string', $properties['note']['type']);
        $this->assertTrue($properties['note']['nullable']);

        // Nullable fields are excluded, everything else is required.
        $this->assertSame(
            ['id', 'status', 'healthy'],
            $spec['components']['schemas']['StatusResponse']['required']
        );

        $this->assertSame(
            '#/components/schemas/StatusResponse',
            $spec['paths']['/status']['get']['responses']['200']['content']['application/json']['schema']['$ref']
        );
    }

    public function test_it_leaves_an_explicit_schema_untouched(): void
    {
        $this->fakeRoutes([
            ['GET', '/status/explicit', [StatusController::class, 'explicit']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $properties = $spec['components']['schemas']['ExplicitResponse']['properties'];

        // Only the manually declared property survives — the class also
        // declares `extra`, which derivation would have picked up had the
        // schema's properties been left empty.
        $this->assertSame(['id'], array_keys($properties));
        $this->assertSame('string', $properties['id']['type']);
    }

    public function test_it_derives_a_nested_object_ref_and_an_enum(): void
    {
        $this->fakeRoutes([
            ['GET', '/status/detailed', [StatusController::class, 'detailed']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $properties = $spec['components']['schemas']['DetailedStatusResponse']['properties'];

        $this->assertSame('string', $properties['health']['type']);
        $this->assertSame(['ok', 'degraded'], $properties['health']['enum']);
        $this->assertSame('#/components/schemas/Meta', $properties['meta']['$ref']);

        $this->assertSame(
            'string',
            $spec['components']['schemas']['Meta']['properties']['region']['type']
        );
    }

    public function test_it_excludes_a_property_inherited_from_a_parent_class(): void
    {
        $this->fakeRoutes([
            ['GET', '/status/inheriting', [StatusController::class, 'inheriting']],
        ]);

        $spec = json_decode(GenerateCommand::buildOpenApi()->toJson(), true);

        $this->assertSame(
            ['status'],
            array_keys($spec['components']['schemas']['InheritingResponse']['properties'])
        );
    }
}
