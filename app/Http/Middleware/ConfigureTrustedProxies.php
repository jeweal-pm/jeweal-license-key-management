<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfigureTrustedProxies
{
    public function handle(Request $request, Closure $next): Response
    {
        Request::setTrustedProxies(
            config('app.trusted_proxies') ?: [],
            Request::HEADER_X_FORWARDED_FOR,
        );

        return $next($request);
    }
}
