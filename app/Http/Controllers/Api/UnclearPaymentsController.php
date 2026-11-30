<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Payment;
use App\Support\Finance\Payments;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Payments that are not assigned yet (R18): booked from the bank to "Unclear payments" until they are assigned to an
 * invoice (POST /payments/{id}/assign), become a credit, are booked on another account here, or are ignored (no payment
 * of this account). Scope finance:write.
 */
class UnclearPaymentsController extends AccountingController
{
    /**
     * Books a payment that is no invoice payment – a donation, a grant, a transfer from an own account – from "Unclear
     * payments" to account (id, exact name or account number; income, expense, liability, other asset or another own
     * bank or cash account), with cost_center for income and expenses, text and date (default the day of the payment, or
     * today when its period is closed; it needs an open period, else 422 with the period and its dates). It can be booked
     * elsewhere again, or assigned to an invoice after all, which books it back.
     */
    public function bookElsewhere(Request $request, int $payment): JsonResponse
    {
        $this->scope('finance:write');
        $model = Payment::query()->findOrFail($payment);
        $data = $request->validate([
            'account' => ['required'], 'cost_center' => ['sometimes', 'nullable'], 'text' => ['sometimes', 'nullable', 'string', 'max:250'], 'date' => ['sometimes', 'nullable', 'date'],
        ]);
        $account = $this->find(Account::class, $data['account'], 'account');
        $center = $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center');
        try {
            app(Payments::class)->bookElsewhere($model, $account, $center?->getKey(), $data['text'] ?? null, $data['date'] ?? null);
        } catch (QueryException $e) {
            throw $e; // a failure of the database is not a refusal, and its message is not for the client
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => FinanceController::payment($model->refresh()->load('invoice', 'suggestedInvoice', 'payer', 'bookedAccount'))]);
    }

    /**
     * "Ignore" (Q27), as in the admin interface: a row of the bank import that is no payment of this account (e.g. imported
     * from the wrong statement, or money the bank sent back) is removed – only a payment that is not assigned yet (unmatched
     * or suggested), not a part split off another one. If it was booked on "Unclear payments", that booking is booked back
     * first (on its day while that period is open, else today; 422 when that day has no open period). Logged. Importing the
     * statement again brings the row back. The answer names the payment that was removed.
     */
    public function ignore(int $payment): JsonResponse
    {
        $this->scope('finance:write');
        $model = Payment::query()->findOrFail($payment);
        $removed = ['id' => $model->id, 'amount' => $model->amount_cents / 100, 'paid_on' => $model->paid_on->toDateString(), 'ignored' => true];
        try {
            app(Payments::class)->ignore($model);
        } catch (QueryException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $removed]);
    }
}
