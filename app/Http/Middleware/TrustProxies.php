<?php

namespace App\Http\Middleware;

use App\Support\Proxy\Proxy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces Laravel's TrustProxies (02g): the proxy of the global settings and KASMIN_TRUSTED_PROXIES decide which addresses
 * and headers are trusted (Proxy::apply()). Runs first, before anything asks for the address of the browser.
 */
class TrustProxies
{
    public function __construct(private readonly Proxy $proxy) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $this->proxy->apply($request);

        return $next($request);
    }
}
