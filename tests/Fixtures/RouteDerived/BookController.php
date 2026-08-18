<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\RouteDerived;

use OpenApi\Attributes as OA;

class BookController
{
    #[OA\Get(
        responses: [
            new OA\Response(response: 200, description: 'A list of books'),
        ]
    )]
    public function index()
    {
    }

    #[OA\Get(
        path: '/books/explicit',
        responses: [
            new OA\Response(response: 200, description: 'Explicit path'),
        ]
    )]
    public function explicit()
    {
    }

    public function update()
    {
    }
}
