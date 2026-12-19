<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\AllocationRule;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Allocation;
use App\Support\Accounting\Backfill;
use App\Support\Accounting\Budgets;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Periods;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\Amount;
use App\Support\LocalTime;
use App\Support\System\TimeBudget;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Periods of the accounting (E1d.1, E1f, E1g, E1h): date ranges without gaps; dates of open periods can change and the
 * bookings move along; allocation keys; closing with a preview; reopening, which also reopens all later periods.
 * Scopes: finance:read, finance:write.
 */
class PeriodsController extends AccountingController
{
    /** All periods, newest first, with status and the cost centres active in them. */
    public function index(): JsonResponse
    {
        $this->scope('finance:read');

        return response()->json(['data' => Period::query()->latest('starts_on')->get()->map(fn (Period $p) => AccountingPresenter::period($p))->values()]);
    }

    /**
     * Which period a day belongs to and whether it can be booked on, as the date fields of the admin interface show it:
     * bookable, the period (the one of the day, else the first or last one in the way) and the message that a booking on
     * the day would get (null when it can be booked). Kasmin never creates a period by itself.
     */
    public function bookingDate(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $day = Carbon::parse((string) $request->validate(['date' => ['required', 'date']])['date'])->startOfDay();
        $periods = app(Periods::class);
        $message = $periods->refusal($day);
        $first = Period::query()->oldest('starts_on')->first();
        $period = Period::of($day) ?? ($first !== null && $day->lt($first->starts_on) ? $first : Period::query()->latest('ends_on')->first());

        return response()->json(['data' => [
            'date' => $day->toDateString(), 'bookable' => $message === null,
            'period' => $period !== null ? AccountingPresenter::period($period) : null, 'message' => $message,
        ]]);
    }

    /**
     * "Use budgets" (0.39): while it is off, the endpoints of the budgets answer 409 with the reason – after the scope, so a
     * token without it learns nothing. The budgets stored stay.
     */
    private function budgetsUsed(): void
    {
        if (! Accounting::budgets()) {
            throw new HttpResponseException(response()->json(['message' => (string) __('accounting.switch.budgets_switched_off_api')], 409));
        }
    }

    /**
     * Creates a period. The first one starts the accounting; every further one follows the last without a gap
     * (starts_on may be left out then) and takes over its active cost centres and allocation keys. It starts with no
     * budget; with copy_budgets true (default false) it takes over the budget of the last period (Q3) – only while
     * "Use budgets" is on (0.39), otherwise 409.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $last = Period::query()->latest('ends_on')->first();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'starts_on' => [$last === null ? 'required' : 'sometimes', 'date'], 'ends_on' => ['required', 'date'],
            'copy_budgets' => ['sometimes', 'boolean'],
        ]);
        if ($data['copy_budgets'] ?? false) {
            $this->budgetsUsed();
        }
        $period = app(Periods::class)->create($data['name'], $data['starts_on'] ?? $last?->ends_on->copy()->addDay() ?? LocalTime::today(), $data['ends_on'], (bool) ($data['copy_budgets'] ?? false));

        return response()->json(['data' => AccountingPresenter::period($period->refresh())], 201);
    }

    /**
     * Changes name and dates of an open period. Bookings belong to a period by their date, so they move along, and
     * the neighbouring period moves with it; moved says how many bookings now belong to another period. With
     * dry_run true nothing is saved and moved says how many would.
     */
    public function update(Request $request, string $period): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Period::class, $period, 'period', true);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'], 'starts_on' => ['sometimes', 'date'], 'ends_on' => ['sometimes', 'date'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        if ($model->isClosed()) {
            throw AccountingException::because('closed', ['period' => $model->name]);
        }
        $start = Carbon::parse($data['starts_on'] ?? $model->starts_on);
        $end = Carbon::parse($data['ends_on'] ?? $model->ends_on);
        $periods = app(Periods::class);
        if ((bool) ($data['dry_run'] ?? false)) {
            return response()->json(['data' => AccountingPresenter::period($model), 'moved' => $periods->movingEntries($model, $start, $end)->count(), 'dry_run' => true]);
        }
        $moved = 0;
        DB::transaction(function () use ($data, $model, $start, $end, $periods, &$moved) {
            if (! $start->equalTo($model->starts_on) || ! $end->equalTo($model->ends_on)) {
                $moved = $periods->move($model, $start, $end)['moved'];
            }
            if (isset($data['name'])) {
                $model->update(['name' => $data['name']]);
            }
        });

        return response()->json(['data' => AccountingPresenter::period($model->refresh()), 'moved' => $moved]);
    }

    /**
     * The allocation key of every cost centre that is allocated: who bears how much of its costs at the closing.
     * kind fixed (amount), percent (percent of what is left after the fixed amounts), rest or share (of the income).
     */
    public function keys(string $period): JsonResponse
    {
        $this->scope('finance:read');
        $model = $this->find(Period::class, $period, 'period', true);

        return response()->json(['data' => CostCenter::query()->where('carries', false)->orderBy('sort')->orderBy('name')->get()
            ->map(fn (CostCenter $source) => $this->key($model, $source))->values()]);
    }

    /**
     * Replaces the key of one allocated cost centre in an open period: rules with target (a cost centre that carries
     * its result), kind and – for fixed – amount or – for percent – percent. The checks of the admin interface apply
     * (no target twice, at most 100 %, one rest, rest or share, nothing left unallocated). An empty list removes the key.
     */
    public function saveKey(Request $request, string $period, string $center): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Period::class, $period, 'period', true);
        $source = $this->find(CostCenter::class, $center, 'cost_center', true);
        $data = $request->validate([
            'rules' => ['present', 'array', 'max:100'], 'rules.*.target' => ['required'], 'rules.*.kind' => ['required', Rule::in(Allocation::KINDS)],
            'rules.*.amount' => ['nullable', 'numeric', Amount::rule(), 'min:0', 'max:100000000'], 'rules.*.percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        if ($model->isClosed()) {
            throw AccountingException::because('closed', ['period' => $model->name]);
        }
        abort_if($source->carries, 422, 'Only a cost centre that is allocated has a key. Change its kind first.');
        $rules = [];
        foreach (array_values($data['rules']) as $i => $rule) {
            $target = $this->find(CostCenter::class, $rule['target'], "rules.{$i}.target");
            if (! $target->carries) {
                throw ValidationException::withMessages(["rules.{$i}.target" => [(string) __('accounting.errors.chain', ['name' => $target->name])]]);
            }
            $rules[] = ['target' => $target->id, 'kind' => (string) $rule['kind'], 'value' => match ($rule['kind']) {
                'fixed' => $this->cents($rule['amount'] ?? 0), 'percent' => (int) round(((float) ($rule['percent'] ?? 0)) * 100), default => 0,
            }];
        }
        $problems = Allocation::validate($rules);
        if ($problems !== []) {
            throw ValidationException::withMessages(['rules' => array_map(fn (string $p) => (string) __('accounting.'.$p), $problems)]);
        }
        DB::transaction(function () use ($model, $source, $rules) {
            AllocationRule::query()->where('period_id', $model->id)->where('source_cost_center_id', $source->id)->delete();
            foreach ($rules as $rule) {
                AllocationRule::query()->create(['period_id' => $model->id, 'source_cost_center_id' => $source->id, 'target_cost_center_id' => $rule['target'], 'kind' => $rule['kind'], 'value' => $rule['value']]);
            }
        });

        return response()->json(['data' => $this->key($model, $source)]);
    }

    /**
     * Books every invoice, credit note, payment and refund from the start of the first period on that has no booking
     * yet (e.g. after a booking failed); bookings that exist stay. Many documents are booked in blocks: the answer is 202
     * with pending true while documents are left (done of total so far) – send the request again, or leave the rest to the
     * cron job. Answers how many bookings were made and what failed (the first 20 with their text, failed counts all).
     */
    public function bookDocuments(): JsonResponse
    {
        $this->scope('finance:write');
        $backfill = app(Backfill::class);
        $backfill->request();
        $status = $backfill->work(new TimeBudget);

        return response()->json(['data' => ['booked' => $status['made'], 'failures' => $status['failures'], 'failed' => $status['failed'],
            'pending' => $status['pending'], 'done' => $status['done'], 'total' => $status['total']]], $status['pending'] ? 202 : 200);
    }

    /**
     * The budget of a period, per cost centre: amount is the planned result (income minus costs, negative for a planned
     * loss); per_account says whether it is the sum of the budgets per account, which accounts lists with the planned
     * amount of each account as the income statement shows it (income and costs positive). While "Use budgets" is off
     * (0.39): 409.
     */
    public function budgets(string $period): JsonResponse
    {
        $this->scope('finance:read');
        $this->budgetsUsed();

        return response()->json(['data' => $this->budgetList($this->find(Period::class, $period, 'period', true))]);
    }

    /**
     * Sets budgets of a period: an item with cost_center and amount sets the planned result of the cost centre; an item
     * with cost_center, account (an income or expense account) and amount sets the budget of the account – the planned
     * income or the planned costs as the income statement shows them, usually positive. Amount 0 removes one; what is not
     * listed stays. A cost centre with account budgets has their sum as its planned result: a planned result typed in
     * before is removed, and a different one is refused (422). The budget of a closed period stays as it was closed (P30):
     * refused (422) – reopen the period to correct it. While "Use budgets" is off (0.39): 409.
     */
    public function saveBudgets(Request $request, string $period): JsonResponse
    {
        $this->scope('finance:write');
        $this->budgetsUsed();
        $model = $this->find(Period::class, $period, 'period', true);
        $data = $request->validate([
            'budgets' => ['required', 'array', 'max:500'], 'budgets.*.cost_center' => ['required'], 'budgets.*.account' => ['sometimes', 'nullable'],
            'budgets.*.amount' => ['required', 'numeric', Amount::rule(), 'min:-1000000', 'max:1000000'],
        ]);
        $results = [];
        $accounts = [];
        foreach (array_values($data['budgets']) as $i => $item) {
            $center = $this->find(CostCenter::class, $item['cost_center'], "budgets.{$i}.cost_center");
            if (! $model->costCenters()->whereKey($center->getKey())->exists()) {
                // As in the admin interface: only cost centres active in the period have a budget there.
                throw ValidationException::withMessages(["budgets.{$i}.cost_center" => ["The cost centre {$center->getAttribute('name')} is not active in the period {$model->name}."]]);
            }
            $account = $this->findOptional(Account::class, $item['account'] ?? null, "budgets.{$i}.account");
            $cents = $this->cents($item['amount']);
            if ($account === null) {
                $results[(int) $center->getKey()] = $cents;
            } elseif (! $account->isResult() && $cents !== 0) { // 0 removes a row, also of an account that changed its type
                throw ValidationException::withMessages(["budgets.{$i}.account" => [(string) __('accounting.errors.budget_account')]]);
            } else {
                $accounts[(int) $center->getKey()][$account->id] = $cents;
            }
        }
        app(Budgets::class)->save($model, $results, $accounts);

        return response()->json(['data' => $this->budgetList($model)]);
    }

    /**
     * Takes over the budget of the period before (Q3), as the button *Budget from previous period*: the planned results
     * and budgets per account of every cost centre active in the period; it replaces the whole budget of the period. At
     * once while that overwrites no value; when values of the period change or go (P31), only with confirm_overwrite true
     * – without it the answer is 422 with their number (values) and the list (changes: cost_center, account – null for a
     * planned result –, old and new as the dialog shows them, new null for a value that goes), and nothing changes. The
     * answer names from, copied, replaced (the values overwritten) and changes. Refused (422) for a closed period, without
     * a period before, or when that has no budget for the active cost centres. While "Use budgets" is off (0.39): 409.
     */
    public function copyBudgets(Request $request, string $period): JsonResponse
    {
        $this->scope('finance:write');
        $this->budgetsUsed();
        $model = $this->find(Period::class, $period, 'period', true);
        $data = $request->validate(['confirm_overwrite' => ['sometimes', 'boolean']]);
        if ($model->isClosed()) {
            throw AccountingException::because('closed', ['period' => $model->name]);
        }
        if (Budgets::previous($model) === null) {
            throw AccountingException::because('budget_no_previous', ['period' => $model->name]);
        }
        $budgets = app(Budgets::class);
        $changes = $budgets->changes($model);
        $confirmed = (bool) ($data['confirm_overwrite'] ?? false);
        if ($changes !== [] && ! $confirmed) {
            return response()->json(['message' => __('accounting.errors.budget_overwrite_changes', ['period' => $model->name, 'count' => count($changes)]).' Send confirm_overwrite true to replace them.',
                'values' => count($changes), 'changes' => self::changes($changes)], 422);
        }
        $copy = $budgets->copyFromPrevious($model, $confirmed);

        return response()->json(['data' => $this->budgetList($model), 'from' => AccountingPresenter::ref($copy['from']), 'copied' => $copy['copied'], 'replaced' => $copy['replaced'],
            'changes' => self::changes($copy['changes'])]);
    }

    /**
     * @param  list<array{cost_center: string, account: string|null, old: int, new: int|null}>  $changes
     * @return list<array{cost_center: string, account: string|null, old: float|int, new: float|int|null}>
     */
    private static function changes(array $changes): array
    {
        return array_map(fn (array $c) => ['cost_center' => $c['cost_center'], 'account' => $c['account'], 'old' => AccountingPresenter::amount($c['old']),
            'new' => $c['new'] !== null ? AccountingPresenter::amount($c['new']) : null], $changes);
    }

    /** @return list<array{cost_center: array{id: int, name: string}|null, amount: float|int, per_account: bool, accounts: list<array<string, mixed>>}> */
    private function budgetList(Period $period): array
    {
        $budgets = app(Budgets::class);
        $planned = $budgets->of($period);
        $perAccount = $budgets->accounts($period);
        $names = Account::query()->whereIn('id', array_merge([], ...array_map(array_keys(...), array_values($perAccount))))->orderBy('sort')->orderBy('name')->get();
        $list = [];
        foreach (CostCenter::query()->whereIn('id', array_keys($planned))->orderBy('sort')->orderBy('name')->get() as $center) {
            $accounts = [];
            foreach ($names as $account) {
                if (isset($perAccount[$center->id][$account->id])) {
                    $accounts[] = ['account' => AccountingPresenter::ref($account), 'type' => $account->type, 'amount' => AccountingPresenter::amount($perAccount[$center->id][$account->id])];
                }
            }
            $list[] = ['cost_center' => AccountingPresenter::ref($center), 'amount' => AccountingPresenter::amount($planned[$center->id]), 'per_account' => $accounts !== [], 'accounts' => $accounts];
        }

        return $list;
    }

    /**
     * What closing would do now: per cost centre the result, the allocation and the result after it; the allocations;
     * per fund the value before, the result and after; warnings (cut fixed amounts, income in no key, a fund that
     * becomes negative) and errors that block the closing. Nothing is saved.
     */
    public function closing(string $period): JsonResponse
    {
        $this->scope('finance:read');
        $model = $this->find(Period::class, $period, 'period', true);

        return response()->json(['data' => ['period' => AccountingPresenter::period($model)] + AccountingPresenter::closing(app(Closing::class)->preview($model))]);
    }

    /**
     * Closes the period, as the preview shows: books the allocations, carries every result into its fund, sets income
     * and expenses back to 0 and locks the period. Periods are closed in the order of their dates; with errors in the
     * preview the answer is 422.
     */
    public function close(string $period): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Period::class, $period, 'period', true);
        $closing = app(Closing::class);
        $preview = $closing->preview($model);
        $closing->close($model);

        $bookings = JournalEntry::query()->where('period_closing_id', $model->id)->orderBy('number')->pluck('number')->all();

        return response()->json(['data' => ['period' => AccountingPresenter::period($model->refresh())] + AccountingPresenter::closing($preview) + ['bookings' => $bookings]]);
    }

    /**
     * Reopens a closed period with a reason. All later closed periods are reopened with it (their opening values
     * change) and their closing bookings are removed. Needs confirm true; without it the answer is 422 with the
     * periods that would be reopened.
     */
    public function reopen(Request $request, string $period): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Period::class, $period, 'period', true);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'confirm' => ['sometimes', 'boolean']]);
        abort_unless($model->isClosed(), 422, 'The period is open.');
        $periods = app(Periods::class);
        $affected = $periods->reopening($model)->map(fn (Period $p) => AccountingPresenter::ref($p))->values()->all();
        if (! (bool) ($data['confirm'] ?? false)) {
            return response()->json(['message' => 'Reopening also reopens every later closed period: '.implode(', ', array_column($affected, 'name')).'. Send confirm true to reopen them.', 'periods' => $affected], 422);
        }

        return response()->json(['data' => $periods->reopen($model, $data['reason'])->map(fn (Period $p) => AccountingPresenter::period($p->refresh()))->values()]);
    }

    /** @return array<string, mixed> */
    private function key(Period $period, CostCenter $source): array
    {
        $rules = AllocationRule::query()->where('period_id', $period->id)->where('source_cost_center_id', $source->id)->with('target')->orderBy('id')->get();

        return ['cost_center' => AccountingPresenter::ref($source), 'rules' => $rules->map(fn (AllocationRule $r) => [
            'target' => AccountingPresenter::ref($r->target), 'kind' => $r->kind,
            'amount' => $r->kind === 'fixed' ? AccountingPresenter::amount((int) $r->value) : null, 'percent' => $r->kind === 'percent' ? $r->value / 100 : null,
        ])->values()->all()];
    }
}
