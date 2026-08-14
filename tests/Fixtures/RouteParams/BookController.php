<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\RouteParams;

use OpenApi\Attributes as OA;

class BookController
{
    #[OA\Get(
        responses: [
            new OA\Response(response: 200, description: 'A single book'),
        ]
    )]
    public function show()
    {
    }

    #[OA\Get(
        parameters: [
            new OA\Parameter(
                name: 'book',
                in: 'path',
                required: true,
                description: 'Explicit book param',
                schema: new OA\Schema(type: 'integer')
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'A single book, explicit param'),
        ]
    )]
    public function showDeclaredParam()
    {
    }
}
