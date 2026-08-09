<?php

namespace AdamFeiss\SwaggerPhp\Tests\Fixtures\Middleware;

use Closure;
use Illuminate\Http\Request;

class AddTestHeader
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $response->headers->set('X-Test-Middleware', 'applied');

        return $response;
    }
}
