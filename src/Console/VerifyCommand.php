<?php

namespace AdamFeiss\SwaggerPhp\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class VerifyCommand extends Command
{
    protected $signature = 'swagger-php:verify';

    protected $description = 'Regenerate the OpenAPI spec and fail if it differs from the committed files';

    public function handle(): int
    {
        $openapi = GenerateCommand::buildOpenApi();

        $ok = $this->verifyOne($openapi, config('swagger-php.paths.output.json'))
            && $this->verifyOne($openapi, config('swagger-php.paths.output.yaml'));

        if (!$ok) {
            $this->error('The committed OpenAPI spec is out of date. Run `swagger-php:generate`.');

            return self::FAILURE;
        }

        $this->info('The committed OpenAPI spec matches the current source.');

        return self::SUCCESS;
    }

    protected function verifyOne(\OpenApi\Annotations\OpenApi $openapi, string $committedPath): bool
    {
        $stub = tempnam(sys_get_temp_dir(), 'swagger-php-');
        $tempPath = $stub.'.'.pathinfo($committedPath, PATHINFO_EXTENSION);

        $openapi->saveAs($tempPath);

        $matches = File::exists($committedPath)
            && File::get($tempPath) === File::get($committedPath);

        File::delete($stub);
        File::delete($tempPath);

        if (!$matches) {
            $this->error("Mismatch: {$committedPath}");
        }

        return $matches;
    }
}
