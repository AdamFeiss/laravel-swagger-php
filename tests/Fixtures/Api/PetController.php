<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\Api;

use OpenApi\Attributes as OA;

#[OA\Info(title: 'Fixture API', version: '1.2.3')]
class PetController
{
    /**
     * Fetch a single pet by id.
     */
    #[OA\Get(
        path: '/pets/{id}',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'A pet'),
        ]
    )]
    public function show(int $id)
    {
    }
}
