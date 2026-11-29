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
 * invoice (POST /payments/{id}/assign), become a credit, or are booked on another account here. Scope finance:write.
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

        return response()->json(['data' => FinanceController::payment($model->refresh()->load('invoice', 'suggestedInvoice', 'household', 'bookedAccount'))]);
    }
}
