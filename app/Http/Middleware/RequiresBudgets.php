<?php

namespace App\Http\Middleware;

use App\Support\Accounting\Accounting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoints of the budgets (0.35, Q3b, "Use budgets"): while it is switched off they answer 409 with the reason, also
 * through MCP. The budgets stored stay and are there again when it is switched on.
 */
class RequiresBudgets
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Accounting::budgets()) {
            return response()->json(['message' => (string) __('accounting.switch.budgets_off_api')], 409);
        }

        return $next($request);
    }
}
