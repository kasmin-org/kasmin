<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\Period;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Chart;
use App\Support\Accounting\ChartOverview;
use App\Support\Api\AccountingPresenter;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The groups of the chart of accounts: one level under the five types, each with its accounts in order. Scopes:
 * finance:read, finance:write. As in the admin interface: a group keeps its type, its name is unique within the type, it is
 * deleted only while it holds no account and is not the last group of its type. The order is changed with `sort` (its place
 * among the groups of the type) and – for the accounts – with `accounts` (all accounts of the group in their new order; an
 * account of another group of the same type moves into it).
 */
class AccountGroupsController extends AccountingController
{
    /**
     * All groups in the order of the chart with their accounts. With `period` (id or exact name) also the balance of every
     * account and the total of every group for that period, as the overview shows them: income and expenses of the period
     * without the closing, assets, liabilities and equity on its last day.
     */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        /** @var array{type?: string|null, period?: mixed} $data */
        $data = $request->validate(['type' => ['sometimes', 'nullable', Rule::in(Chart::TYPES)], 'period' => ['sometimes', 'nullable']]);
        $period = $this->findOptional(Period::class, $data['period'] ?? null, 'period');
        $totals = [];
        $balances = [];
        if ($period !== null) {
            $overview = app(ChartOverview::class)->build($period);
            foreach ([$overview['result']['left'], $overview['result']['right'], $overview['balance']['left'], $overview['balance']['right']] as $side) {
                foreach ($side['sections'] as $section) {
                    foreach ($section['groups'] as $group) {
                        $totals[$group['group']->id] = $group['total'];
                        foreach ($group['rows'] as $row) {
                            $balances[$row['account']->id] = $row['cents'];
                        }
                    }
                }
            }
        }
        $groups = Chart::groups($data['type'] ?? null);

        return response()->json(['data' => $groups->map(fn (AccountGroup $g) => $this->present($g, $period !== null ? ['totals' => $totals, 'balances' => $balances] : null))->values(),
            'period' => AccountingPresenter::ref($period)]);
    }

    /** Creates a group: type and name; at the end of its type unless `sort` gives its place. */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        /** @var array{type: string, name: string, sort?: int} $data */
        $data = $request->validate([
            'type' => ['required', Rule::in(Chart::TYPES)],
            'name' => ['required', 'string', 'max:120', Rule::unique('account_groups', 'name')->where('type', $request->string('type')->toString())],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);
        $group = AccountGroup::query()->create(['type' => $data['type'], 'name' => trim($data['name']),
            'sort' => $data['sort'] ?? Chart::int(AccountGroup::query()->where('type', $data['type'])->max('sort')) + 10]);
        Chart::renumber();

        return response()->json(['data' => $this->present($group->refresh())], 201);
    }

    /**
     * Changes a group: its name, its place (`sort`: before the groups with a higher number) and the order of its accounts
     * (`accounts`: ids or exact names, all of the group in their new order; an account of another group of the same type moves
     * into this one, an account of another type is refused). The type of a group never changes.
     */
    #[BodyParameter('type', 'Not changeable: a group keeps its type, sending it answers 422.', type: 'string')]
    public function update(Request $request, string $group): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->groupOf($group);
        /** @var array{name?: string, sort?: int, accounts?: list<mixed>} $data */
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('account_groups', 'name')->where('type', $model->type)->ignore($model->id)],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'accounts' => ['sometimes', 'array', 'max:1000'],
            'type' => ['prohibited'],
        ]);
        if (isset($data['name'])) {
            $model->update(['name' => trim($data['name'])]);
        }
        if (isset($data['sort'])) {
            // Placed among the groups of the type by the number given (renumbered in steps of 10 afterwards).
            $model->update(['sort' => $data['sort']]);
            $ids = AccountGroup::query()->where('type', $model->type)->get()->sortBy(fn (AccountGroup $g) => [$g->sort, $g->id === $model->id ? 0 : 1, $g->id])->pluck('id')->all();
            $ids = Chart::ids($ids);
            Chart::arrangeGroups($model->type, $ids);
        }
        if (isset($data['accounts'])) {
            $ids = array_map(fn (mixed $ref): int => $this->find(Account::class, $ref, 'accounts')->id, $data['accounts']);
            try {
                Chart::arrange($model, $ids);
            } catch (AccountingException $e) {
                throw ValidationException::withMessages(['accounts' => [$e->getMessage()]]);
            }
        }

        return response()->json(['data' => $this->present($model->refresh())]);
    }

    /** Deletes an empty group (422 while it holds accounts or is the last group of its type). */
    public function destroy(string $group): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->groupOf($group);
        $why = Chart::whyGroupStays($model);
        abort_if($why !== null, 422, (string) $why);
        $model->delete();
        Chart::renumber();

        return response()->json(['data' => null]);
    }

    /**
     * @param  array{totals: array<int, int>, balances: array<int, int>}|null  $period
     * @return array<string, mixed>
     */
    private function present(AccountGroup $group, ?array $period = null): array
    {
        $accounts = $group->accounts()->orderBy('sort')->orderBy('id')->get();
        $data = [
            'id' => $group->id, 'name' => $group->name, 'type' => $group->type, 'sort' => $group->sort,
            'deletable' => Chart::whyGroupStays($group) === null,
            'accounts' => $accounts->map(fn (Account $a) => ['id' => $a->id, 'name' => $a->name, 'number' => $a->number, 'active' => $a->active, 'system' => $a->system_key !== null]
                + ($period !== null ? ['balance' => AccountingPresenter::amount($period['balances'][$a->id] ?? 0)] : []))->values()->all(),
        ];
        if ($period !== null) {
            $data['total'] = AccountingPresenter::amount($period['totals'][$group->id] ?? 0);
        }

        return $data;
    }

    /** A group in the path: by id, or by an exact name that only one group has. */
    private function groupOf(string $reference): AccountGroup
    {
        $found = AccountGroup::query()->where(fn ($q) => $q->when(ctype_digit($reference), fn ($q) => $q->orWhere('id', (int) $reference))->orWhere('name', $reference))->limit(2)->get();
        if ($found->count() > 1) {
            throw ValidationException::withMessages(['group' => ["“{$reference}” is ambiguous: use the id."]]);
        }

        return $found->first() ?? throw (new ModelNotFoundException)->setModel(AccountGroup::class);
    }
}
