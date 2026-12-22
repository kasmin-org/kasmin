<?php

namespace App\Http\Middleware;

use App\Support\People\Children;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks the endpoints of legal guardians: while "Use children and legal guardians" is off their MCP tools are not listed. REST answers as
 * before (adding a legal guardian is refused with 422 and the reason in the controller), so this passes every request on.
 */
class RequiresChildren implements SwitchedFunction
{
    public static function reason(string $part = ''): ?string
    {
        return Children::used() ? null : (string) __('switches.off_api.children');
    }

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
