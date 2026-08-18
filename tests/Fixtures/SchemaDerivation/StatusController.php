<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

use OpenApi\Attributes as OA;

class StatusController
{
    #[OA\Response(
        response: 200,
        description: 'The service is up.',
        content: new OA\JsonContent(ref: StatusResponse::class),
    )]
    public function show()
    {
    }

    #[OA\Response(
        response: 200,
        description: 'Explicit properties win over derivation.',
        content: new OA\JsonContent(ref: ExplicitResponse::class),
    )]
    public function explicit()
    {
    }

    #[OA\Response(
        response: 200,
        description: 'A nested object and an enum both derive.',
        content: new OA\JsonContent(ref: DetailedStatusResponse::class),
    )]
    public function detailed()
    {
    }

    #[OA\Response(
        response: 200,
        description: 'A property inherited from a parent class is excluded.',
        content: new OA\JsonContent(ref: InheritingResponse::class),
    )]
    public function inheriting()
    {
    }

    #[OA\Response(
        response: 200,
        description: 'Properties derive from an Eloquent Model.',
        content: new OA\JsonContent(ref: ApiClientModel::class),
    )]
    public function model()
    {
    }
}
