<?php

namespace App\Http\Middleware;

use App\Models\Person;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSecondFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $person = $request->user();
        if ($person instanceof Person && $person->requiresSecondFactor() && ! $request->session()->get('two_factor_passed')) {
            return redirect()->guest(route('two-factor'));
        }

        return $next($request);
    }
}
