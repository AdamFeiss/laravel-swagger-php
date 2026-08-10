<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\Invokable;

use OpenApi\Attributes as OA;

class PingController
{
    #[OA\Get(
        responses: [
            new OA\Response(response: 200, description: 'pong'),
        ]
    )]
    public function __invoke()
    {
    }
}
