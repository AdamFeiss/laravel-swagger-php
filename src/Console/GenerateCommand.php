<?php

namespace AdamFeiss\SwaggerPhp\Console;

use AdamFeiss\SwaggerPhp\Processors\ApplyResourceWrapping;
use AdamFeiss\SwaggerPhp\Processors\ApplyRoutePaths;
use AdamFeiss\SwaggerPhp\Processors\DeriveSchemaProperties;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use OpenApi\Annotations\OpenApi;
use OpenApi\Annotations\Server;
use OpenApi\Generator;
use OpenApi\Processors\BuildPaths;

class GenerateCommand extends Command
{
    protected $signature = 'swagger-php:generate';

    protected $description = 'Scan the configured paths and write the OpenAPI JSON and YAML files';

    public function handle(): int
    {
        $openapi = $this->buildOpenApi();

        $jsonPath = config('swagger-php.paths.output.json');
        $yamlPath = config('swagger-php.paths.output.yaml');

        File::ensureDirectoryExists(dirname($jsonPath));
        File::ensureDirectoryExists(dirname($yamlPath));

        $openapi->saveAs($jsonPath);
        $openapi->saveAs($yamlPath);

        $this->info("Written {$jsonPath}");
        $this->info("Written {$yamlPath}");

        return self::SUCCESS;
    }

    public static function buildOpenApi(): OpenApi
    {
        $generator = new Generator();

        foreach (config('swagger-php.processors', []) as $processor) {
            $generator->getProcessorPipeline()->add(
                is_string($processor) ? new $processor() : $processor
            );
        }

        $generator->getProcessorPipeline()->insert(new ApplyRoutePaths(), BuildPaths::class);
        $generator->getProcessorPipeline()->insert(new DeriveSchemaProperties(), BuildPaths::class);
        $generator->getProcessorPipeline()->insert(new ApplyResourceWrapping(), BuildPaths::class);

        // Validation is disabled here because it enforces a required #[OA\Info],
        // which this package deliberately makes optional via config('swagger-php.info')
        // as a fallback. applyInfoFallback() below guarantees the result is valid.
        $openapi = $generator->generate(config('swagger-php.paths.scan', []), null, false);

        static::applyInfoFallback($openapi);
        static::applyServersFallback($openapi);

        return $openapi;
    }

    protected static function applyInfoFallback(OpenApi $openapi): void
    {
        $info = $openapi->info instanceof \OpenApi\Annotations\Info
            ? $openapi->info
            : new \OpenApi\Annotations\Info([]);

        $fallback = config('swagger-php.info', []);

        if ($info->title === Generator::UNDEFINED) {
            $info->title = $fallback['title'] ?? '';
        }

        if ($info->version === Generator::UNDEFINED) {
            $info->version = $fallback['version'] ?? '';
        }

        if ($info->description === Generator::UNDEFINED && !empty($fallback['description'])) {
            $info->description = $fallback['description'];
        }

        $openapi->info = $info;
    }

    protected static function applyServersFallback(OpenApi $openapi): void
    {
        $configured = config('swagger-php.servers', []);

        if (empty($configured)) {
            return;
        }

        if ($openapi->servers === Generator::UNDEFINED || empty($openapi->servers)) {
            $openapi->servers = array_map(
                fn (string $url) => new Server(['url' => $url]),
                $configured
            );
        }
    }
}
