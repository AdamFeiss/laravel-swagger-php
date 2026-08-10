<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\Processors;

use OpenApi\Analysis;

class AddGeneratedByExtension
{
    public function __invoke(Analysis $analysis): void
    {
        $analysis->openapi->x = ['generated-by' => 'test-processor'];
    }
}
