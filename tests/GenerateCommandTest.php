<?php

namespace AdamFeiss\SwaggerPhp\Tests;

class GenerateCommandTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('swagger-php.paths.scan', [__DIR__.'/Fixtures/Api']);
        $app['config']->set('swagger-php.paths.output.json', sys_get_temp_dir().'/swagger-php-test/openapi.json');
        $app['config']->set('swagger-php.paths.output.yaml', sys_get_temp_dir().'/swagger-php-test/openapi.yaml');
    }

    protected function tearDown(): void
    {
        @array_map('unlink', glob(sys_get_temp_dir().'/swagger-php-test/*'));
        @rmdir(sys_get_temp_dir().'/swagger-php-test');

        parent::tearDown();
    }

    public function test_it_generates_json_and_yaml_from_attributes(): void
    {
        $this->artisan('swagger-php:generate')->assertSuccessful();

        $jsonPath = config('swagger-php.paths.output.json');
        $yamlPath = config('swagger-php.paths.output.yaml');

        $this->assertFileExists($jsonPath);
        $this->assertFileExists($yamlPath);

        $spec = json_decode(file_get_contents($jsonPath), true);

        $this->assertSame('Fixture API', $spec['info']['title']);
        $this->assertSame('1.2.3', $spec['info']['version']);
        $this->assertArrayHasKey('/pets/{id}', $spec['paths']);
        $this->assertSame(
            'Fetch a single pet by id.',
            $spec['paths']['/pets/{id}']['get']['summary']
        );
    }

    public function test_it_applies_configured_processors(): void
    {
        config(['swagger-php.processors' => [
            \AdamFeiss\SwaggerPhp\Tests\Fixtures\Processors\AddGeneratedByExtension::class,
        ]]);

        $this->artisan('swagger-php:generate')->assertSuccessful();

        $spec = json_decode(file_get_contents(config('swagger-php.paths.output.json')), true);

        $this->assertSame('test-processor', $spec['x-generated-by']);
    }

    public function test_it_falls_back_to_config_info_when_source_has_none(): void
    {
        config(['swagger-php.paths.scan' => [__DIR__.'/Fixtures/NoInfo']]);
        config(['swagger-php.info' => ['title' => 'Fallback Title', 'version' => '9.9.9', 'description' => null]]);

        $this->artisan('swagger-php:generate')->assertSuccessful();

        $spec = json_decode(file_get_contents(config('swagger-php.paths.output.json')), true);

        $this->assertSame('Fallback Title', $spec['info']['title']);
        $this->assertSame('9.9.9', $spec['info']['version']);
    }
}
