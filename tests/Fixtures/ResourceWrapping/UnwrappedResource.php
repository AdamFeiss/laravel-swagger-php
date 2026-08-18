<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\ResourceWrapping;

use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema]
class UnwrappedResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(
        public readonly int $id,
    ) {
    }
}
