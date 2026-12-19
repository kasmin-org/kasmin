<?php

namespace App\Http\Middleware;

use App\Support\Mail\Letters;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The print queue and the address labels (N11, 34): while "Use letters by post" is off they answer 409 with the reason, also through MCP. */
class RequiresLetters
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Letters::used()) {
            return response()->json(['message' => (string) __('letters.switch.off_api')], 409);
        }
        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
