<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\CostCenter;
use App\Support\Accounting\Chart;
use App\Support\Api\AccountingPresenter;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The chart of accounts (E1): what is booked. Scopes: finance:read, finance:write. As in the admin interface, system
 * accounts (bank, receivables, funds …) keep their type, the type of an account with bookings – or one that a membership type,
 * an instalment, a flat rate, a budget, an open document, a bank statement line, a SEPA file or an advance names (145B, Chart::
 * whyTypeLocked) – cannot change, and only own accounts without bookings can be deleted. Package 19: every account is in a group of its type (`group`); the type comes from the group when only the
 * group is sent.
 */
class AccountsController extends AccountingController
{
    /**
     * All accounts in the order of the chart with type, money account (bank, cash), standard cost centre and the
     * balance today; bank and cash accounts also with the funds on them. Filter by type, money (bank, cash, any) and
     * active.
     */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate([
            'type' => ['sometimes', 'nullable', Rule::in(Account::TYPES)], 'money' => ['sometimes', 'nullable', Rule::in(['bank', 'cash', 'any'])],
            'active' => ['sometimes', 'nullable', Rule::in(['0', '1', 'true', 'false'])],
        ]);
        $accounts = Account::query()->with('defaultCostCenter', 'group')
            ->when($data['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($data['money'] ?? null, fn ($q, $money) => $money === 'any' ? $q->whereNotNull('money') : $q->where('money', $money))
            ->when(isset($data['active']), fn ($q) => $q->where('active', in_array($data['active'], ['1', 'true'], true)))
            ->orderBy('sort')->orderBy('id')->get();

        return response()->json(['data' => $accounts->map(fn (Account $a) => AccountingPresenter::account($a))->values()]);
    }

    /**
     * Creates an account: the name and the group (the account gets the type of the group). Follow-up N1 (171): without a group – or
     * with a type and no group – 422 "group missing" with the groups of the type (`groups`: id and name) to choose from; the
     * account is not put into some group silently.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $account = Account::query()->create($this->data($request, null));
        Chart::renumber();

        return response()->json(['data' => AccountingPresenter::account($account->refresh())], 201);
    }

    /** Changes an account; only the fields that are sent change. */
    public function update(Request $request, string $account): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Account::class, $account, 'account', true);
        $model->update($this->data($request, $model));
        Chart::renumber(); // a new sort number puts the account at that place of its group

        return response()->json(['data' => AccountingPresenter::account($model->refresh())]);
    }

    /** Deletes an own account without bookings (422 for system accounts and accounts with bookings: switch them off instead). */
    public function destroy(string $account): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Account::class, $account, 'account', true);
        abort_if($model->system_key !== null || $model->lines()->exists(), 422, 'System accounts and accounts with bookings cannot be deleted. Switch the account off (active false) instead.');
        $model->delete();
        Chart::renumber();

        return response()->json(['data' => null]);
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?Account $account): array
    {
        $need = $account === null ? 'required' : 'sometimes';
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'name' => [$need, 'string', 'max:120', Rule::unique('accounts', 'name')->ignore($account?->id)],
            'type' => [$account === null && ! $request->filled('group') ? 'required' : 'sometimes', Rule::in(Account::TYPES)],
            'group' => ['sometimes', 'nullable'],
            'money' => ['sometimes', 'nullable', Rule::in(['bank', 'cash'])],
            'iban' => ['sometimes', 'nullable', 'string', 'max:42'],
            'default_cost_center' => ['sometimes', 'nullable'],
            'active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);
        // Package 19: the group decides the type; a type that does not match the group is refused.
        $sentType = isset($data['type']) && is_string($data['type']) ? $data['type'] : null;
        $group = isset($data['group']) && $data['group'] !== '' ? $this->group($data['group'], $sentType) : null;
        unset($data['group']);
        if ($group !== null && $sentType !== null && $sentType !== $group->type) {
            throw ValidationException::withMessages(['group' => ["The group “{$group->name}” belongs to the type {$group->type}, not {$sentType}."]]);
        }
        $type = $group->type ?? $sentType ?? (string) $account?->type;
        $data['type'] = $type;
        if ($group !== null) {
            $data['account_group_id'] = $group->id;
        }
        if ($account !== null && $type !== $account->type && ($why = Chart::whyTypeLocked($account)) !== null) {
            throw ValidationException::withMessages(['type' => [$why]]);
        }
        // N1 (171): a new account, or one that changes its type, names its group; else the groups of the type are listed.
        if ($group === null && ($account === null || $type !== $account->type)) {
            $groups = AccountGroup::query()->where('type', $type)->orderBy('sort')->orderBy('id')->get(['id', 'name']);
            $message = (string) __('api.account_group_missing', ['type' => $type, 'groups' => $groups->pluck('name')->implode(', ')]);
            throw new HttpResponseException(response()->json(['message' => $message, 'errors' => ['group' => [$message]],
                'groups' => $groups->map(fn (AccountGroup $g) => ['id' => $g->id, 'name' => $g->name])->values()], 422));
        }
        // Only assets are money accounts, only bank accounts have an IBAN, only income and expenses a standard cost centre.
        $money = array_key_exists('money', $data) ? $data['money'] : $account?->money;
        if ($type !== 'asset' && $money !== null) {
            abort_if(($data['money'] ?? null) !== null, 422, 'Only asset accounts can be bank or cash accounts.');
            $data['money'] = $money = null;
        }
        if (array_key_exists('iban', $data)) {
            $data['iban'] = $data['iban'] !== null ? strtoupper(str_replace(' ', '', (string) $data['iban'])) : null;
            abort_if($data['iban'] !== null && $money !== 'bank', 422, 'Only bank accounts have an IBAN.');
        }
        if (array_key_exists('default_cost_center', $data)) {
            $center = $this->findOptional(CostCenter::class, $data['default_cost_center'], 'default_cost_center');
            abort_if($center !== null && ! in_array($type, ['income', 'expense'], true), 422, 'Only income and expense accounts have a standard cost centre.');
            $data['default_cost_center_id'] = $center?->id;
            unset($data['default_cost_center']);
        } elseif (! in_array($type, ['income', 'expense'], true) && $account?->default_cost_center_id !== null) {
            $data['default_cost_center_id'] = null;
        }

        return $data;
    }

    /**
     * A group by id, or by its exact name – within the type when one is sent (the same name can be a group of income and one of
     * expenses, e.g. "Events").
     */
    private function group(mixed $reference, mixed $type): AccountGroup
    {
        $text = is_scalar($reference) ? (string) $reference : '';
        $found = AccountGroup::query()->where(function ($query) use ($text, $type) {
            if (ctype_digit($text)) {
                $query->orWhere('id', (int) $text);
            }
            $query->orWhere(fn ($q) => $q->where('name', $text)->when(is_string($type) && $type !== '', fn ($q) => $q->where('type', $type)));
        })->limit(2)->get();
        if ($found->count() !== 1) {
            throw ValidationException::withMessages(['group' => [$found->isEmpty() ? "Unknown group: “{$text}”." : "“{$text}” is ambiguous: use the id or send the type."]]);
        }

        return $found->firstOrFail();
    }
}
