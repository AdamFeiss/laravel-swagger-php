<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\SchemaDerivation;

enum ApiClientRole: string
{
    case Admin = 'admin';
    case Member = 'member';
}
