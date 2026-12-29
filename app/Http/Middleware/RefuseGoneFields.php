<?php

namespace App\Http\Middleware;

use App\Support\Api\GoneFields;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request of the REST API that still sends a field the admin interface no longer has (GoneFields): 422, the field
 * named as no longer supported with what to do instead. Nothing of the request is done.
 */
class RefuseGoneFields
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $action = $request->route()?->getActionName();
        $gone = is_string($action) ? GoneFields::of($action) : [];
        if ($gone !== [] && ($errors = GoneFields::find($request->all(), $gone)) !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $next($request);
    }
}
