<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

use OpenApi\Attributes as OA;

#[OA\Schema]
class DetailedStatusResponse
{
    public function __construct(
        public readonly Health $health,
        public readonly Meta $meta,
    ) {
    }
}
