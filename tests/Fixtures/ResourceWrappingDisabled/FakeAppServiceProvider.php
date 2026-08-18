<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\ResourceWrappingDisabled;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

/**
 * Stands in for a real app's AppServiceProvider::boot() — present here
 * only so ApplyResourceWrapping's scanned-source grep for a global
 * `JsonResource::withoutWrapping()` call has something to find.
 */
class FakeAppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        JsonResource::withoutWrapping();
    }
}
