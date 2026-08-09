<?php

namespace AdamFeiss\SwaggerPhp\Tests;

class VerifyCommandTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('swagger-php.paths.scan', [__DIR__.'/Fixtures/Api']);
        $app['config']->set('swagger-php.paths.output.json', sys_get_temp_dir().'/swagger-php-verify/openapi.json');
        $app['config']->set('swagger-php.paths.output.yaml', sys_get_temp_dir().'/swagger-php-verify/openapi.yaml');
    }

    protected function tearDown(): void
    {
        @array_map('unlink', glob(sys_get_temp_dir().'/swagger-php-verify/*'));
        @rmdir(sys_get_temp_dir().'/swagger-php-verify');

        parent::tearDown();
    }

    public function test_it_passes_when_committed_files_match_source(): void
    {
        $this->artisan('swagger-php:generate')->assertSuccessful();

        $this->artisan('swagger-php:verify')->assertSuccessful();
    }

    public function test_it_fails_when_committed_json_is_stale(): void
    {
        $this->artisan('swagger-php:generate')->assertSuccessful();

        file_put_contents(config('swagger-php.paths.output.json'), '{"stale": true}');

        $this->artisan('swagger-php:verify')->assertFailed();
    }

    public function test_it_fails_when_no_file_has_been_committed_yet(): void
    {
        $this->artisan('swagger-php:verify')->assertFailed();
    }
}
