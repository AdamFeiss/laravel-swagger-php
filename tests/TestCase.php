<?php

namespace AdamFeiss\SwaggerPhp\Tests;

use AdamFeiss\SwaggerPhp\SwaggerPhpServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            SwaggerPhpServiceProvider::class,
        ];
    }
}
