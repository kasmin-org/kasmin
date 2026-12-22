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
 * With a part ("expenses", "balance_sheet", "budgets", "cost_centers", "funds") the endpoints also need the switch of that part.
 */
class RequiresAccounting implements SwitchedFunction
{
    public static function reason(string $part = ''): ?string
    {
        return match (true) {
            ! Accounting::used() => (string) __('accounting.switch.off_api'),
            $part === 'expenses' && ! Accounting::expenses() => (string) __('accounting.switch.expenses_off_api'),
            $part === 'balance_sheet' && ! Accounting::balanceSheet() => (string) __('accounting.switch.balance_sheet_off_api'),
            $part === 'budgets' && ! Accounting::budgets() => (string) __('accounting.switch.budgets_switched_off_api'),
            $part === 'cost_centers' && ! Accounting::costCenters() => (string) __('switches.off_api.cost_centers'),
            $part === 'funds' && ! Accounting::funds() => (string) __('switches.off_api.funds'),
            default => null,
        };
    }

    /** Parts that only mark their endpoints for the MCP tools: the controllers answer 409 after the scope, so a token without it learns nothing. */
    private const array MARKS_ONLY = ['cost_centers', 'funds', 'budgets'];

    public function handle(Request $request, Closure $next, string $part = ''): Response
    {
        $off = in_array($part, self::MARKS_ONLY, true) ? null : self::reason($part);
        if ($off !== null) {
            return response()->json(['message' => $off], 409);
        }

        return $next($request);
    }
}
