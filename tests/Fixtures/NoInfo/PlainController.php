<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\NoInfo;

use OpenApi\Attributes as OA;

class PlainController
{
    #[OA\Get(path: '/ping', responses: [new OA\Response(response: 200, description: 'pong')])]
    public function ping()
    {
    }
}
