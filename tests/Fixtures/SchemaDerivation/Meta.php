<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

use OpenApi\Attributes as OA;

#[OA\Schema]
class Meta
{
    public function __construct(public readonly string $region)
    {
    }
}
