<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\BareResponse;

use OpenApi\Attributes as OA;

class StatusController
{
    #[OA\Response(
        response: 200,
        description: 'The service is up.',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'status', type: 'string', example: 'ok'),
            ],
        ),
    )]
    #[OA\Response(response: 500, description: 'Something went wrong.')]
    public function show()
    {
    }
}
