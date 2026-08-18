<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\ResourceWrapping;

use OpenApi\Attributes as OA;

class ResourceController
{
    #[OA\Response(
        response: 200,
        description: 'The authenticated API client.',
        content: new OA\JsonContent(ref: MeResource::class),
    )]
    public function me()
    {
    }

    #[OA\Response(
        response: 200,
        description: 'A resource with wrapping turned off for itself.',
        content: new OA\JsonContent(ref: UnwrappedResource::class),
    )]
    public function unwrapped()
    {
    }
}
