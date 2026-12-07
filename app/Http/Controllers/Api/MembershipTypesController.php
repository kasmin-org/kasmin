<?php

namespace App\Http\Controllers\Api;

use App\Casts\OneText;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Support\Api\Amount;
use App\Support\Finance\FirstYearFees;
use App\Support\Records\Records;
use App\Support\Records\UniqueName;
use Dedoc\Scramble\Attributes\BodyParameter;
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
    #[BodyParameter('name', 'Name of the type (unique).', required: true, type: 'string')]
    #[BodyParameter('pays_fee', 'Membership fee (shown as "Membership fee" in the admin interface): members of this type pay a fee – open-ended types one per calendar year.', type: 'boolean')]
    #[BodyParameter('fee', 'Yearly fee in the currency (e.g. 40.00).', type: 'number')]
    #[BodyParameter('revenue_account', 'Income account of the fee: id or exact name. Required (package 16): a new type without it gets Membership fees; null or empty is refused.', type: 'string')]
    #[BodyParameter('cost_center', 'Cost centre of the fee: id or exact name; null: the standard.', type: 'string')]
    #[BodyParameter('joining_fee', 'Joining fee for new memberships (V18), e.g. 2500.00; 0: none. Independent of pays_fee (package 17); the first instalment is invoiced at once when somebody joins.', type: 'number')]
    #[BodyParameter('joining_fee_installments', 'The joining fee in this many instalments (1–20): the first when joining, one more with the first membership fee of each following year.', type: 'integer')]
    #[BodyParameter('first_year', 'Fee in the year of joining (yearly interval only): full, cutoff (first_year_percent from first_year_from), monthly (from the month of joining) or none (from the next full year).', type: 'string')]
    #[BodyParameter('first_year_from', 'With cutoff: the day of the year as MM-DD, e.g. 07-01.', type: 'string')]
    #[BodyParameter('first_year_percent', 'With cutoff: the share of the fee from that day, in percent (0–100).', type: 'integer')]
    #[BodyParameter('validity', 'Duration of the type: year (open-ended – runs until it is ended; with a membership fee, one fee per calendar year) or event (for the duration of an event, V3); fixed once it has memberships. The value names stay as they are.', type: 'string')]
    #[BodyParameter('consent_text', 'With validity event: the text of the consent when registering; null: the standard text.', type: 'string')]
    #[BodyParameter('fee_interval', 'Package 17: the period one fee is for – month, quarter, half_year or year (default). The fee is the fee of one period; every period has an invoice of its own. A type whose fee is an instalment of an event that has not ended stays yearly (422).', type: 'string')]
    #[BodyParameter('fee_run', 'Package 17: when the invoices of a period are made – manual (only with year: the run of a chosen year is started by hand, default), start (by Kasmin on the first day of the period) or before (fee_run_days before it).', type: 'string')]
    #[BodyParameter('fee_run_days', 'With fee_run before: how many days before the first day of the period (1–365).', type: 'integer')]
    #[BodyParameter('fee_due_days', 'Days until an invoice of the membership fee is due (0–365); null: the setting of the invoices.', type: 'integer')]
    #[BodyParameter('joining_fee_due_days', 'Days until the invoice of the joining fee is due (0–365); null: the setting of the invoices.', type: 'integer')]
    #[BodyParameter('first_period', 'Package 17b (147C): joining in the middle of a shorter period (not yearly) pays months (by months from the month of joining, default) or full (the full first period).', type: 'string')]
    #[BodyParameter('fee_approval', 'Package 17b (148B): the invoices Kasmin makes by itself (fee_run start or before) wait for the approvers (default true); false: they are made and sent at once.', type: 'boolean')]
    #[BodyParameter('nonpayment_end_days', 'Package 18: the membership ends this many days after the last reminder of an unpaid invoice of its fee (1–365; always after approval, automation membership_nonpayment); null or 0: off (default). Only for open-ended types with a membership fee.', type: 'integer')]
    public function store(Request $request): JsonResponse
    {
        $this->scope('people:write');
        $type = MembershipType::query()->create($this->data($request, null));

        return response()->json(['data' => $this->present($type)], 201);
    }

    /**
     * Changes the names, whether the type pays a fee, the yearly fee, what the fee is booked on (the income account is required,
     * package 16), the joining fee for new
     * memberships (joining_fee, joining_fee_installments) and the fee in the year of joining (first_year: full, cutoff with
     * first_year_from MM-DD and first_year_percent, or monthly), what it is valid for (validity: year or event, V3; fixed once the
     * type has memberships) and the text of the consent for the duration of an event (consent_text). Package 17: the interval of
     * the fee (fee_interval: month, quarter, half_year, year), when its invoices are made (fee_run: manual – only yearly –, start,
     * before with fee_run_days) and the days until the invoices of the fee and of the joining fee are due (fee_due_days,
     * joining_fee_due_days; null = the setting of the invoices). Package 18: the days after the last reminder until an unpaid fee
     * ends the membership (nonpayment_end_days; null or 0 = off).
     */
    #[BodyParameter('name', 'Name of the type (unique).', required: false, type: 'string')]
    #[BodyParameter('pays_fee', 'Membership fee (shown as "Membership fee" in the admin interface): members of this type pay a fee – open-ended types one per calendar year.', type: 'boolean')]
    #[BodyParameter('fee', 'Yearly fee in the currency (e.g. 40.00).', type: 'number')]
    #[BodyParameter('revenue_account', 'Income account of the fee: id or exact name. Required (package 16): a new type without it gets Membership fees; null or empty is refused.', type: 'string')]
    #[BodyParameter('cost_center', 'Cost centre of the fee: id or exact name; null: the standard.', type: 'string')]
    #[BodyParameter('joining_fee', 'Joining fee for new memberships (V18), e.g. 2500.00; 0: none. Independent of pays_fee (package 17); the first instalment is invoiced at once when somebody joins.', type: 'number')]
    #[BodyParameter('joining_fee_installments', 'The joining fee in this many instalments (1–20): the first when joining, one more with the first membership fee of each following year.', type: 'integer')]
    #[BodyParameter('first_year', 'Fee in the year of joining (yearly interval only): full, cutoff (first_year_percent from first_year_from), monthly (from the month of joining) or none (from the next full year).', type: 'string')]
    #[BodyParameter('first_year_from', 'With cutoff: the day of the year as MM-DD, e.g. 07-01.', type: 'string')]
    #[BodyParameter('first_year_percent', 'With cutoff: the share of the fee from that day, in percent (0–100).', type: 'integer')]
    #[BodyParameter('validity', 'Duration of the type: year (open-ended – runs until it is ended; with a membership fee, one fee per calendar year) or event (for the duration of an event, V3); fixed once it has memberships. The value names stay as they are.', type: 'string')]
    #[BodyParameter('consent_text', 'With validity event: the text of the consent when registering; null: the standard text.', type: 'string')]
    #[BodyParameter('fee_interval', 'Package 17: the period one fee is for – month, quarter, half_year or year (default). The fee is the fee of one period; every period has an invoice of its own. A type whose fee is an instalment of an event that has not ended stays yearly (422).', type: 'string')]
    #[BodyParameter('fee_run', 'Package 17: when the invoices of a period are made – manual (only with year: the run of a chosen year is started by hand, default), start (by Kasmin on the first day of the period) or before (fee_run_days before it).', type: 'string')]
    #[BodyParameter('fee_run_days', 'With fee_run before: how many days before the first day of the period (1–365).', type: 'integer')]
    #[BodyParameter('fee_due_days', 'Days until an invoice of the membership fee is due (0–365); null: the setting of the invoices.', type: 'integer')]
    #[BodyParameter('joining_fee_due_days', 'Days until the invoice of the joining fee is due (0–365); null: the setting of the invoices.', type: 'integer')]
    #[BodyParameter('first_period', 'Package 17b (147C): joining in the middle of a shorter period (not yearly) pays months (by months from the month of joining, default) or full (the full first period).', type: 'string')]
    #[BodyParameter('fee_approval', 'Package 17b (148B): the invoices Kasmin makes by itself (fee_run start or before) wait for the approvers (default true); false: they are made and sent at once.', type: 'boolean')]
    #[BodyParameter('nonpayment_end_days', 'Package 18: the membership ends this many days after the last reminder of an unpaid invoice of its fee (1–365; always after approval, automation membership_nonpayment); null or 0: off (default). Only for open-ended types with a membership fee.', type: 'integer')]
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
        $request->merge(OneText::collapse($request->only('name'), ['name']));
        $data = $request->validate([
            'name' => [$need, 'string', 'max:150', new UniqueName(MembershipType::query(), $model?->getKey())],
            'pays_fee' => ['sometimes', 'boolean'],
            'fee' => ['sometimes', 'numeric', Amount::rule(), 'min:0', 'max:100000'],
            'revenue_account' => ['sometimes', 'nullable'], 'cost_center' => ['sometimes', 'nullable'], // id or exact name
            // V18: joining fee (once or in yearly instalments) and the fee of the year of joining
            'joining_fee' => ['sometimes', 'numeric', Amount::rule(), 'min:0', 'max:1000000'], 'joining_fee_installments' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'first_year' => ['sometimes', Rule::in(FirstYearFees::RULES)], 'first_year_from' => ['sometimes', 'date_format:m-d'],
            'first_year_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            // V3: open-ended (year) or for the duration of an event, with the text of the consent (null = the standard text)
            'validity' => ['sometimes', Rule::in(MembershipType::VALIDITIES)], 'consent_text' => ['sometimes', 'nullable', 'string', 'max:2000'],
            // Package 17: interval, when the invoices are made, days until they are due (null = the setting of the invoices)
            'fee_interval' => ['sometimes', Rule::in(MembershipType::INTERVALS)], 'fee_run' => ['sometimes', Rule::in(MembershipType::RUNS)],
            'fee_run_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'fee_due_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'], 'joining_fee_due_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            // Package 18: days after the last reminder until an unpaid fee ends the membership (null or 0 = off)
            'nonpayment_end_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            // Package 17b: joining in the middle of a shorter period (147C), approval of the invoices per type (148B)
            'first_period' => ['sometimes', Rule::in(MembershipType::FIRST_PERIODS)], 'fee_approval' => ['sometimes', 'boolean'],
        ]);
        $data = $this->feeRun(is_array($data) ? $data : [], $model);
        // Review of package 17: the fee as an instalment of an event is a yearly fee – such a type stays yearly while the event runs.
        if ($model !== null && isset($data['fee_interval']) && $data['fee_interval'] !== 'year' && ($event = $model->eventInstalmentTitle()) !== null) {
            throw ValidationException::withMessages(['fee_interval' => [(string) __('memberships.interval_event_instalment', ['event' => $event])]]);
        }
        if ($model !== null && isset($data['validity']) && $data['validity'] !== $model->validity && Membership::query()->where('membership_type_id', $model->id)->exists()) {
            throw ValidationException::withMessages(['validity' => [(string) __('event_memberships.validity_locked')]]);
        }
        if (array_key_exists('fee', $data)) {
            $data['fee_cents'] = Amount::cents($data['fee']);
        }
        if (array_key_exists('joining_fee', $data)) {
            $data['joining_fee_cents'] = Amount::cents($data['joining_fee']);
        }
        if (array_key_exists('revenue_account', $data)) {
            // Package 16 (5b): every type has an income account; left out, a new type gets Membership fees (MembershipType).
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
     * Package 17: only the yearly interval is invoiced by hand; a shorter one that would still be "by hand" is invoiced on the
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
            'validity' => $t->validity, 'consent_text' => $t->consent_text, 'consent' => $t->validity === 'event' ? $t->consentText() : null,
            'fee_interval' => $t->fee_interval, 'fee_run' => $t->fee_run, 'fee_run_days' => $t->fee_run === 'before' ? $t->fee_run_days : null,
            'fee_due_days' => $t->fee_due_days, 'joining_fee_due_days' => $t->joining_fee_due_days, 'nonpayment_end_days' => $t->nonpayment_end_days,
            'first_period' => $t->first_period, 'fee_approval' => $t->fee_approval];
    }
}
