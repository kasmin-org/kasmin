<?php

namespace App\Http\Middleware;

use App\Support\Accounting\Accounting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoints of the accounting (0.33, "Use accounting"): while it is switched off, Kasmin only invoices – periods,
 * bookings, reports, expense claims, suppliers, fixed assets, deposits and the outgoing payments
 * answer 409 with the reason, also through MCP. Invoices, payments, refunds and the invoice archive stay.
 *
 * With a part ("expenses", "balance_sheet") the endpoints also need the switch of that part (N11).
 */
class RequiresAccounting
{
    public function handle(Request $request, Closure $next, string $part = ''): Response
    {
        $off = match (true) {
            ! Accounting::used() => 'off_api',
            $part === 'expenses' && ! Accounting::expenses() => 'expenses_off_api',
            $part === 'balance_sheet' && ! Accounting::balanceSheet() => 'balance_sheet_off_api',
            default => null,
        };
        if ($off !== null) {
            return response()->json(['message' => (string) __('accounting.switch.'.$off)], 409);
        }

        return $next($request);
    }
}
