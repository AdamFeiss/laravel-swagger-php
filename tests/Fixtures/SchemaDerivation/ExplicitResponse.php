<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

use OpenApi\Attributes as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'id', type: 'string'),
])]
class ExplicitResponse
{
    public function __construct(
        public readonly int $id,
        public readonly string $extra,
    ) {
    }
}
