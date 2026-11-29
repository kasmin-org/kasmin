<?php

namespace App\Http\Controllers;

use App\Models\ExpenseClaim;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The receipt of an expense claim for the finance roles of the admin interface (E1d.3). */
class ExpenseReceiptController extends Controller
{
    public function show(Request $request, int $claim): StreamedResponse
    {
        $person = $request->user();
        abort_unless($person instanceof Person && $person->canViewFinance(), 403);
        abort_unless(Accounting::used(), 404); // switched off, nothing of the accounting is reachable (0.33)
        $model = ExpenseClaim::query()->findOrFail($claim);
        Audit::record('expense_claim.receipt_viewed', $model);

        return PortalExpensesController::download($model);
    }
}
