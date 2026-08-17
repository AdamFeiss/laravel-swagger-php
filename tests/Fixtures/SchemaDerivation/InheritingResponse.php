<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

use OpenApi\Attributes as OA;

#[OA\Schema]
class InheritingResponse extends BaseResource
{
    public readonly string $status;

    public function __construct(string $status)
    {
        $this->status = $status;
    }
}
