<?php

namespace App\Http\Middleware;

use App\Support\Webhooks\Webhooks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The webhooks: while "Use webhooks" is off their endpoints answer 409 with the reason, also through MCP. */
class RequiresWebhooks implements SwitchedFunction
{
    public static function reason(string $part = ''): ?string
    {
        return Webhooks::used() ? null : (string) __('webhooks.switch.off_api');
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
