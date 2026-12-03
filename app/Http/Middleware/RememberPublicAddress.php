<?php

namespace App\Http\Middleware;

use App\Support\Auth\Permissions;
use App\Support\System\PublicUrl;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 02e: while no public address is set, the address an administrator opens the admin interface with is remembered – it is
 * the proposal of the system status and of the global settings (before APP_URL). Nothing happens once one is set.
 */
class RememberPublicAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Permissions::administrator()) {
            PublicUrl::remember($request);
        }

        return $next($request);
    }
}
