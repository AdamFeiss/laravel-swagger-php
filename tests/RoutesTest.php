<?php

namespace AdamFeiss\SwaggerPhp\Tests;

class RoutesTest extends TestCase
{
    protected array $additionalConfig = [];

    protected function defineEnvironment($app): void
    {
        $app['config']->set('swagger-php.paths.output.json', __DIR__.'/Fixtures/committed.json');
        $app['config']->set('swagger-php.paths.output.yaml', __DIR__.'/Fixtures/committed.yaml');

        foreach ($this->additionalConfig as $key => $value) {
            $app['config']->set($key, $value);
        }
    }

    public function test_routes_are_absent_by_default(): void
    {
        $this->get('/api-docs.json')->assertNotFound();
        $this->get('/api-docs.yaml')->assertNotFound();
    }

    public function test_json_route_serves_the_committed_file_when_enabled(): void
    {
        $this->additionalConfig = ['swagger-php.routes.json.enabled' => true];
        $this->refreshApplication();

        $this->get('/api-docs.json')
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_yaml_route_is_still_disabled_when_only_json_is_enabled(): void
    {
        $this->additionalConfig = ['swagger-php.routes.json.enabled' => true];
        $this->refreshApplication();

        $this->get('/api-docs.yaml')->assertNotFound();
    }

    public function test_yaml_route_serves_the_committed_file_when_enabled(): void
    {
        $this->additionalConfig = ['swagger-php.routes.yaml.enabled' => true];
        $this->refreshApplication();

        $this->get('/api-docs.yaml')
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/yaml');
    }

    public function test_configured_middleware_is_applied_to_routes(): void
    {
        $this->additionalConfig = [
            'swagger-php.routes.json.enabled' => true,
            'swagger-php.routes.middleware' => [
                \AdamFeiss\SwaggerPhp\Tests\Fixtures\Middleware\AddTestHeader::class,
            ],
        ];
        $this->refreshApplication();

        $this->get('/api-docs.json')
            ->assertSuccessful()
            ->assertHeader('X-Test-Middleware', 'applied');
    }
}
