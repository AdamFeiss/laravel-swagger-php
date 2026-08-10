<?php

namespace AdamFeiss\SwaggerPhp;

use AdamFeiss\SwaggerPhp\Console\GenerateCommand;
use AdamFeiss\SwaggerPhp\Console\VerifyCommand;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class SwaggerPhpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/swagger-php.php', 'swagger-php');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/swagger-php.php' => config_path('swagger-php.php'),
            ], 'swagger-php-config');

            $this->commands([
                GenerateCommand::class,
                VerifyCommand::class,
            ]);
        }

        $this->registerRoutes();
    }

    protected function registerRoutes(): void
    {
        $middleware = config('swagger-php.routes.middleware', []);

        if (config('swagger-php.routes.json.enabled')) {
            Route::middleware($middleware)->get(config('swagger-php.routes.json.path'), function () {
                return response()
                    ->file(config('swagger-php.paths.output.json'), [
                        'Content-Type' => 'application/json',
                    ]);
            });
        }

        if (config('swagger-php.routes.yaml.enabled')) {
            Route::middleware($middleware)->get(config('swagger-php.routes.yaml.path'), function () {
                return response()
                    ->file(config('swagger-php.paths.output.yaml'), [
                        'Content-Type' => 'application/yaml',
                    ]);
            });
        }
    }
}
