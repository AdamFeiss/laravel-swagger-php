<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\ResourceWrapping;

use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema]
class MeResource extends JsonResource
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
    ) {
    }
}
