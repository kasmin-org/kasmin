<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\MembershipType;
use App\Support\Api\Amount;
use App\Support\Api\Fields\ApiFields;
use App\Support\Api\Fields\MembershipTypeFields;
use App\Support\Finance\FirstYearFees;
use App\Support\Records\Records;
use App\Support\Records\UniqueName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Membership types with their yearly fee. Scopes: people:read, people:write. A type is addressed by its id or its exact
 * name; names are unique.
 */
class MembershipTypesController extends ApiController
{
    /** All membership types. */
    public function index(): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->map(fn (MembershipType $t) => $this->present($t))->values()]);
    }

    /** Creates a membership type. */
    #[ApiFields(MembershipTypeFields::class, create: true)]
    public function store(Request $request): JsonResponse
    {
        $this->scope('people:write');
        $type = MembershipType::query()->create($this->data($request, null));

        return response()->json(['data' => $this->present($type)], 201);
    }

    /**
     * Changes the names, whether the type pays a fee, the yearly fee, what the fee is booked on (the income account is required),
     * the joining fee for new
     * memberships (joining_fee, joining_fee_installments) and the fee in the year of joining (first_year: full, cutoff with
     * first_year_from MM-DD and first_year_percent, or monthly) and the text of the consent to a membership of the type for the duration of an event
     * (consent_text). The interval of
     * the fee (fee_interval: month, quarter, half_year, year), when its invoices are made (fee_run: manual – only yearly –, start,
     * before with fee_run_days) and the days until the invoices of the fee and of the joining fee are due (fee_due_days,
     * joining_fee_due_days; null = the setting of the invoices). The days after the last reminder until an unpaid fee
     * ends the membership (nonpayment_end_days; null or 0 = off).
     */
    #[ApiFields(MembershipTypeFields::class, create: false)]
    public function update(Request $request, string $type): JsonResponse
    {
        $this->scope('people:write');
        $model = Records::findOrFail(MembershipType::query(), $type, 'type');
        $model->update($this->data($request, $model));

        return response()->json(['data' => $this->present($model)]);
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?MembershipType $model): array
    {
        $need = $model === null ? 'required' : 'sometimes';
        $data = $request->validate([
            'name' => [$need, 'string', 'max:150', new UniqueName(MembershipType::query(), $model?->getKey())],
            'pays_fee' => ['sometimes', 'boolean'],
            'fee' => ['sometimes', 'numeric', Amount::rule(), 'min:0', 'max:100000'],
            'revenue_account' => ['sometimes', 'nullable'], 'cost_center' => ['sometimes', 'nullable'], // id or exact name
            // Joining fee (once or in yearly instalments) and the fee of the year of joining
            'joining_fee' => ['sometimes', 'numeric', Amount::rule(), 'min:0', 'max:1000000'], 'joining_fee_installments' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'first_year' => ['sometimes', Rule::in(FirstYearFees::RULES)], 'first_year_from' => ['sometimes', 'date_format:m-d'],
            'first_year_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            // the text of the consent to a membership for the duration of an event (null = the standard text)
            'consent_text' => ['sometimes', 'nullable', 'string', 'max:2000'],
            // Interval, when the invoices are made, days until they are due (null = the setting of the invoices)
            'fee_interval' => ['sometimes', Rule::in(MembershipType::INTERVALS)], 'fee_run' => ['sometimes', Rule::in(MembershipType::RUNS)],
            'fee_run_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'fee_due_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'], 'joining_fee_due_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            // Days after the last reminder until an unpaid fee ends the membership (null or 0 = off)
            'nonpayment_end_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            // Joining in the middle of a shorter period, approval of the invoices per type
            'first_period' => ['sometimes', Rule::in(MembershipType::FIRST_PERIODS)], 'fee_approval' => ['sometimes', 'boolean'],
        ]);
        $data = $this->feeRun(is_array($data) ? $data : [], $model);
        // The fee as an instalment of an event is a yearly fee – such a type stays yearly while the event runs.
        if ($model !== null && isset($data['fee_interval']) && $data['fee_interval'] !== 'year' && ($event = $model->eventInstalmentTitle()) !== null) {
            throw ValidationException::withMessages(['fee_interval' => [(string) __('memberships.interval_event_instalment', ['event' => $event])]]);
        }
        if (array_key_exists('fee', $data)) {
            $data['fee_cents'] = Amount::cents($data['fee']);
        }
        if (array_key_exists('joining_fee', $data)) {
            $data['joining_fee_cents'] = Amount::cents($data['joining_fee']);
        }
        if (array_key_exists('revenue_account', $data)) {
            // Every type has an income account; left out, a new type gets Membership fees (MembershipType).
            $account = $data['revenue_account'] === null || $data['revenue_account'] === '' ? null : $this->revenueAccountRef($data['revenue_account'], 'revenue_account');
            if ($account === null) {
                throw ValidationException::withMessages(['revenue_account' => [(string) __('accounting.fields.type_revenue_required')]]);
            }
            $data['revenue_account_id'] = $account;
        }
        if (array_key_exists('cost_center', $data)) {
            $data['cost_center_id'] = $this->costCenterRef($data['cost_center'], 'cost_center');
        }

        return array_diff_key($data, array_flip(['fee', 'joining_fee', 'revenue_account', 'cost_center']));
    }

    /**
     * Only the yearly interval is invoiced by hand; a shorter one that would still be "by hand" is invoiced on the
     * first day of the period; "before" needs its days.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function feeRun(array $data, ?MembershipType $model): array
    {
        $interval = $data['fee_interval'] ?? $model->fee_interval ?? 'year';
        if (($data['fee_run'] ?? null) === 'manual' && $interval !== 'year') {
            throw ValidationException::withMessages(['fee_run' => [(string) __('memberships.fee_run_manual_yearly')]]);
        }
        if (isset($data['fee_interval']) && $interval !== 'year' && ! isset($data['fee_run']) && ($model->fee_run ?? 'manual') === 'manual') {
            $data['fee_run'] = 'start'; // shorter periods are invoiced by Kasmin, never by hand
        }
        $days = $data['fee_run_days'] ?? $model->fee_run_days ?? 0;
        if (($data['fee_run'] ?? $model->fee_run ?? 'manual') === 'before' && (! is_numeric($days) || (int) $days < 1)) {
            throw ValidationException::withMessages(['fee_run_days' => [(string) __('validation.required', ['attribute' => 'fee_run_days'])]]);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function present(MembershipType $t): array
    {
        return ['id' => (int) $t->getKey(), 'name' => $t->name, 'pays_fee' => (bool) $t->getAttribute('pays_fee'), 'fee' => (int) $t->fee_cents / 100,
            'revenue_account' => $t->revenue_account_id !== null ? Account::query()->whereKey($t->revenue_account_id)->value('name') : null, 'revenue_account_id' => $t->revenue_account_id,
            'cost_center' => $t->cost_center_id !== null ? CostCenter::query()->whereKey($t->cost_center_id)->value('name') : null, 'cost_center_id' => $t->cost_center_id,
            'joining_fee' => $t->joining_fee_cents / 100, 'joining_fee_installments' => $t->joining_fee_installments,
            'first_year' => $t->first_year, 'first_year_from' => $t->first_year_from, 'first_year_percent' => $t->first_year_percent,
            'consent_text' => $t->consent_text, 'consent' => $t->consentText(),
            'fee_interval' => $t->fee_interval, 'fee_run' => $t->fee_run, 'fee_run_days' => $t->fee_run === 'before' ? $t->fee_run_days : null,
            'fee_due_days' => $t->fee_due_days, 'joining_fee_due_days' => $t->joining_fee_due_days, 'nonpayment_end_days' => $t->nonpayment_end_days,
            'first_period' => $t->first_period, 'fee_approval' => $t->fee_approval];
    }
}
