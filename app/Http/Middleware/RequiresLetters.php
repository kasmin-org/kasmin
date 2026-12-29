<?php

namespace App\Http\Middleware;

use App\Support\Mail\Letters;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The print queue and the address labels: while "Use letters by post" is off they answer 409 with the reason, also through MCP. */
class RequiresLetters implements SwitchedFunction
{
    public static function reason(string $part = ''): ?string
    {
        return Letters::used() ? null : (string) __('letters.switch.off_api');
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (($off = self::reason()) !== null) {
            return response()->json(['message' => $off], 409);
        }
        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
