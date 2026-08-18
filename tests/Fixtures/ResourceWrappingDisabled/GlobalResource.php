<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\ResourceWrappingDisabled;

use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema]
class GlobalResource extends JsonResource
{
    public function __construct(
        public readonly int $id,
    ) {
    }
}
