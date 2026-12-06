<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\FixedAsset;
use App\Models\Person;
use App\Support\Accounting\FixedAssets;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\Amount;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fixed assets (0.33): the register with the book value by the plan, depreciated by months at every closing. Accounts
 * and cost centres by id, exact name or account number; amounts as decimals. Scopes: finance:read, finance:write.
 */
class FixedAssetsController extends AccountingController
{
    /** All assets, the newest first; filter disposed (true/false) and account. */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['disposed' => ['sometimes', 'boolean'], 'account' => ['sometimes', 'nullable']]);
        $account = $this->findOptional(Account::class, $data['account'] ?? null, 'account');
        $assets = FixedAsset::query()->with('account', 'depreciationAccount', 'costCenter', 'disposalAccount', 'supplierInvoice')
            ->when(array_key_exists('disposed', $data), fn ($q) => $data['disposed'] ? $q->whereNotNull('disposed_on') : $q->whereNull('disposed_on'))
            ->when($account, fn ($q, Account $a) => $q->where('account_id', $a->id))
            ->latest('acquired_on')->orderByDesc('id')->get();

        return response()->json(['data' => $assets->map(fn (FixedAsset $a) => self::asset($a))->values()]);
    }

    /**
     * Registers an asset: name, acquired_on, cost, useful_life_years, account (asset account, default the equipment),
     * depreciation_account, cost_center, acquisition = existing (already booked, also the opening booking) or booking
     * (Kasmin types in the booking now, from paid_from), opening_value (only for an asset bought before the first period:
     * its book value then), note. Bought with a supplier invoice? Enter the invoice on the asset account instead.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            ...$this->rules(true),
            'acquisition' => ['sometimes', Rule::in(['existing', 'booking'])], 'paid_from' => ['required_if:acquisition,booking', 'nullable'],
        ]);
        $values = $this->values($data);
        $values['acquisition'] = (string) ($data['acquisition'] ?? 'existing');
        $values['paid_from_account_id'] = isset($data['paid_from']) ? $this->moneyAccount($data['paid_from'], 'paid_from')->id : null;
        $asset = app(FixedAssets::class)->register($values, $this->user());

        return response()->json(['data' => self::asset($asset->refresh())], 201);
    }

    /**
     * Changes the fields that are sent. Name, note, cost_center and depreciation_account always; acquired_on, cost and
     * account only while Kasmin booked nothing for the acquisition; useful_life_years and opening_value only while no
     * depreciation is booked.
     */
    public function update(Request $request, int $asset): JsonResponse
    {
        $this->scope('finance:write');
        $model = FixedAsset::query()->findOrFail($asset);
        app(FixedAssets::class)->update($model, $this->values($request->validate($this->rules(false))));

        return response()->json(['data' => self::asset($model->refresh())]);
    }

    /** Deletes an asset entered by mistake while nothing is booked for it; a booking of the acquisition typed in by Kasmin is reversed. */
    public function destroy(int $asset): JsonResponse
    {
        $this->scope('finance:write');
        app(FixedAssets::class)->delete(FixedAsset::query()->findOrFail($asset));

        return response()->json(['data' => null]);
    }

    /**
     * Disposes of or sells the asset on a day (date): the depreciation of the period up to then, the rest of the book value
     * as an expense, proceeds (with account, the bank or cash account they came into) as income; note what happened.
     */
    public function dispose(Request $request, int $asset): JsonResponse
    {
        $this->scope('finance:write');
        $model = FixedAsset::query()->findOrFail($asset);
        $data = $request->validate([
            'date' => ['required', 'date'], 'proceeds' => ['sometimes', 'nullable', 'numeric', Amount::rule(), 'min:0', 'max:100000000'], 'account' => ['sometimes', 'nullable'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $proceeds = isset($data['proceeds']) ? $this->cents($data['proceeds']) : 0;
        $into = $proceeds > 0 ? $this->moneyAccount($data['account'] ?? null, 'account') : null;
        app(FixedAssets::class)->dispose($model, (string) $data['date'], $proceeds, $into, $data['note'] ?? null, $this->user());

        return response()->json(['data' => self::asset($model->refresh())]);
    }

    /** Undoes a disposal while its period is open: its bookings are reversed. */
    public function undo(int $asset): JsonResponse
    {
        $this->scope('finance:write');
        $model = FixedAsset::query()->findOrFail($asset);
        app(FixedAssets::class)->undoDisposal($model, $this->user());

        return response()->json(['data' => self::asset($model->refresh())]);
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $create): array
    {
        $required = $create ? ['required'] : ['sometimes'];

        return [
            'name' => [...$required, 'string', 'max:120'], 'acquired_on' => [...$required, 'date'], 'cost' => [...$required, 'numeric', Amount::rule(), 'min:0.01', 'max:100000000'],
            'useful_life_years' => [...$required, 'integer', 'min:1', 'max:100'], 'account' => ['sometimes', 'nullable'], 'depreciation_account' => ['sometimes', 'nullable'],
            'cost_center' => ['sometimes', 'nullable'], 'opening_value' => ['sometimes', 'nullable', 'numeric', Amount::rule(), 'min:0', 'max:100000000'], 'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name?: string|null, acquired_on?: string|null, cost_cents?: int|null, useful_life_years?: int|string|null, account_id?: int|string|null, depreciation_account_id?: int|string|null, cost_center_id?: int|string|null, opening_value_cents?: int|null, note?: string|null}
     */
    private function values(array $data): array
    {
        $values = [];
        foreach (['name', 'acquired_on', 'note'] as $field) {
            if (array_key_exists($field, $data)) {
                $values[$field] = $data[$field] === null ? null : (string) $data[$field];
            }
        }
        if (array_key_exists('cost', $data)) {
            $values['cost_cents'] = $this->cents($data['cost']);
        }
        if (array_key_exists('useful_life_years', $data)) {
            $values['useful_life_years'] = (int) $data['useful_life_years'];
        }
        if (array_key_exists('opening_value', $data)) {
            $values['opening_value_cents'] = $data['opening_value'] === null ? null : $this->cents($data['opening_value']);
        }
        foreach (['account' => Account::class, 'depreciation_account' => Account::class, 'cost_center' => CostCenter::class] as $field => $class) {
            if (array_key_exists($field, $data)) {
                $values[$field.'_id'] = $this->findOptional($class, $data[$field], $field)?->id;
            }
        }

        return $values;
    }

    /** A bank or cash account by id, exact name or number, or "bank" / "cash" for the standard ones. */
    private function moneyAccount(mixed $value, string $field): Account
    {
        $account = in_array($value, ['bank', 'cash'], true) ? Account::query()->where('system_key', $value)->first() : ($value === null ? null : $this->find(Account::class, $value, $field));
        if ($account === null || $account->money === null) {
            throw ValidationException::withMessages([$field => ['Choose a bank or cash account (id, name, or "bank" or "cash").']]);
        }

        return $account;
    }

    private function user(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(401);
    }

    /** @return array<string, mixed> */
    public static function asset(FixedAsset $a): array
    {
        $plan = app(FixedAssets::class);
        $start = $plan->startValue($a);

        return [
            'id' => $a->id, 'name' => $a->name, 'acquired_on' => $a->acquired_on->toDateString(), 'cost' => $a->cost_cents / 100, 'useful_life_years' => $a->useful_life_years,
            'depreciation_per_year' => intdiv($a->cost_cents, max(1, $a->useful_life_years)) / 100, 'account' => AccountingPresenter::ref($a->account),
            'depreciation_account' => AccountingPresenter::ref($a->depreciationAccount), 'cost_center' => AccountingPresenter::ref($a->costCenter),
            'acquisition' => $a->acquisition, 'supplier_invoice' => $a->supplier_invoice_id !== null ? ['id' => $a->supplier_invoice_id, 'number' => $a->supplierInvoice?->number] : null,
            'acquisition_booking' => $a->acquisition_entry_id, 'opening_value' => $a->opening_value_cents !== null ? $a->opening_value_cents / 100 : null,
            'start_value' => $start !== null ? $start / 100 : null, 'book_value' => $plan->bookValue($a, LocalTime::today()) / 100,
            'disposed_on' => $a->disposed_on?->toDateString(), 'disposal_proceeds' => $a->disposal_proceeds_cents !== null ? $a->disposal_proceeds_cents / 100 : null,
            'disposal_account' => AccountingPresenter::ref($a->disposalAccount), 'disposal_note' => $a->disposal_note, 'note' => $a->note, 'has_bookings' => $plan->hasBookings($a),
        ];
    }
}
