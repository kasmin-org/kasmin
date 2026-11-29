<?php

namespace App\Http\Middleware;

use App\Support\Accounting\Accounting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoints of the accounting (0.33, "Use accounting"): while it is switched off, Kasmin only invoices – periods,
 * bookings, reports, expense claims, advances, flat rates, suppliers, fixed assets, deposits and the outgoing payments
 * answer 409 with the reason, also through MCP. Invoices, payments, refunds and the invoice archive stay.
 */
class RequiresAccounting
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Accounting::used()) {
            return response()->json(['message' => (string) __('accounting.switch.off_api')], 409);
        }

        return $next($request);
    }
}
