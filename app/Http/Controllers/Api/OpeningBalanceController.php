<?php

namespace App\Http\Controllers\Api;

use App\Support\Accounting\Opening;
use App\Support\Accounting\OpeningBalance;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\Amount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The opening balance sheet (package 19, 118): what the organisation had and owed on the first day of the accounting. Scopes:
 * finance:read, finance:write. As in the admin interface: changeable while the first period is open; each change books only
 * the difference as a booking of the kind "opening" on the start day; a difference between the sides goes to the general fund;
 * the open items from the documents (`automatic`) are read only.
 */
class OpeningBalanceController extends AccountingController
{
    /**
     * The lines of the opening balance sheet – per account of the assets and liabilities and per fund (`key`, `side`, `amount`,
     * `automatic` for the open items Kasmin finds itself) – with the totals of both sides, the difference, the start day and
     * whether it can be changed.
     */
    public function show(): JsonResponse
    {
        $this->scope('finance:read');

        return response()->json(['data' => $this->state([])]);
    }

    /**
     * Books the opening balance sheet: `values` maps the `key` of a line to its amount on the start day; lines not sent keep
     * theirs. With `preview` true nothing is booked: the answer shows the totals and the difference that would go to the general
     * fund. Answers the opening balance sheet and the booking made (null when nothing changed).
     */
    public function update(Request $request): JsonResponse
    {
        $this->scope($request->boolean('preview') ? 'finance:read' : 'finance:write');
        /** @var array{values: array<string, mixed>, preview?: bool} $data */
        $data = $request->validate([
            'values' => ['required', 'array', 'max:500'],
            'values.*' => ['required', 'numeric', 'min:-100000000', 'max:100000000', Amount::rule()],
            'preview' => ['sometimes', 'boolean'],
        ]);
        $values = [];
        foreach ($data['values'] as $key => $amount) {
            $values[$key] = $this->cents($amount);
        }
        if ($request->boolean('preview')) {
            return response()->json(['data' => $this->state($values), 'booking' => null]);
        }
        $entry = app(OpeningBalance::class)->save($values, is_numeric(auth()->id()) ? (int) auth()->id() : null);

        return response()->json(['data' => $this->state([]), 'booking' => $entry !== null ? ['id' => $entry->id, 'number' => $entry->number] : null]);
    }

    /**
     * @param  array<string, int>  $values
     * @return array<string, mixed>
     */
    private function state(array $values): array
    {
        $balance = app(OpeningBalance::class);
        $check = $balance->check($values);
        $start = app(Opening::class)->start();

        return [
            'start' => $start?->toDateString(), 'editable' => $balance->period() !== null,
            'lines' => array_map(fn (array $row) => [
                'key' => $row['key'], 'side' => $row['side'] === 'asset' ? 'assets' : 'liabilities', 'label' => $row['label'],
                'account' => AccountingPresenter::ref($row['account']), 'fund' => AccountingPresenter::ref($row['fund']),
                'amount' => AccountingPresenter::amount($row['automatic'] ? $row['cents'] : ($values[$row['key']] ?? $row['cents'])), 'automatic' => $row['automatic'],
            ], $balance->rows()),
            'assets' => AccountingPresenter::amount($check['assets']), 'liabilities' => AccountingPresenter::amount($check['liabilities']),
            'difference' => AccountingPresenter::amount($check['difference']), 'general_fund' => AccountingPresenter::amount($check['general_fund']),
        ];
    }
}
