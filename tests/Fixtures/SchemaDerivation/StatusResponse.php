<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

use OpenApi\Attributes as OA;

#[OA\Schema]
class StatusResponse
{
    public function __construct(
        public readonly int $id,
        public readonly string $status,
        public readonly ?string $note,
        public readonly bool $healthy,
    ) {
    }
}
