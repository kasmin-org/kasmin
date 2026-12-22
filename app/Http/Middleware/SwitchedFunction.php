<?php

namespace App\Http\Middleware;

/**
 * A middleware that closes the endpoints of a function while its switch is off. REST answers 409 with the reason; the MCP tools of
 * such an endpoint are not listed at all (ApiTool reads it from the route, so there is one source).
 */
interface SwitchedFunction
{
    /** Why the function is off (the text of the 409), or null while it is on; $part is the parameter of the middleware. */
    public static function reason(string $part = ''): ?string;
}
