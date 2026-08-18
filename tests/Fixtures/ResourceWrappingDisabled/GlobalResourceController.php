<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\ResourceWrappingDisabled;

use OpenApi\Attributes as OA;

class GlobalResourceController
{
    #[OA\Response(
        response: 200,
        description: 'Wrapping is off app-wide.',
        content: new OA\JsonContent(ref: GlobalResource::class),
    )]
    public function show()
    {
    }
}
