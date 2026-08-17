<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

enum Health: string
{
    case Ok = 'ok';
    case Degraded = 'degraded';
}
