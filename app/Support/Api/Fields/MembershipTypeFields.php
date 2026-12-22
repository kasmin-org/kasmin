<?php

namespace App\Support\Api\Fields;

/** The fields of a membership type for creating and changing it. */
final class MembershipTypeFields extends ApiFieldSet
{
    public static function fields(): array
    {
        return [
            'name' => ['type' => 'string', 'description' => 'name, unique among the membership types', 'create' => true],
            'pays_fee' => ['type' => 'boolean', 'description' => 'membership fee: whether members of this type pay a fee, one per period (fee_interval)'],
            'fee' => ['type' => 'number', 'description' => 'yearly fee in the invoice currency'],
            'revenue_account' => ['type' => 'string', 'description' => 'income account the fees are booked on: id or exact name; every type has one – a new type without it gets Membership fees, and it cannot be emptied (an empty value is left out, the account stays)'],
            'cost_center' => ['type' => 'string', 'description' => 'cost centre the fees are booked on, also as an instalment of an event: id or exact name (empty: the one of the event)'],
            'joining_fee' => ['type' => 'number', 'description' => 'joining fee new memberships of this type owe, independent of pays_fee; its invoice is made at once when somebody joins; 0 = none'],
            'joining_fee_installments' => ['type' => 'integer', 'description' => 'in how many instalments the joining fee is charged (1–20, default 1): the first when joining, one more with the first membership fee of each following year'],
            'first_year' => ['type' => 'string', 'description' => 'fee in the year of joining (yearly interval only): full; cutoff = first_year_percent from the day first_year_from; monthly = the months from the month of joining; none = from the next full year', 'enum' => ['full', 'cutoff', 'monthly', 'none']],
            'first_year_from' => ['type' => 'string', 'description' => 'for cutoff: day of the year MM-DD, e.g. 07-01'],
            'first_year_percent' => ['type' => 'integer', 'description' => 'for cutoff: share in percent, e.g. 50'],
            'consent_text' => ['type' => 'string', 'description' => 'the text people consent to when a registration makes them members of this type for the duration of an event; empty = the standard text'],
            'fee_interval' => ['type' => 'string', 'description' => 'the period one fee is for (default year); the fee is per period, every period has an invoice of its own; periods follow the calendar; a type whose fee is an instalment of an event that has not ended stays yearly', 'enum' => ['month', 'quarter', 'half_year', 'year']],
            'fee_run' => ['type' => 'string', 'description' => 'when the invoices of a period are made: manual = the run of a chosen year by hand (yearly only, default); start = by Kasmin on the first day of the period; before = fee_run_days before it', 'enum' => ['manual', 'start', 'before']],
            'fee_run_days' => ['type' => 'integer', 'description' => 'for fee_run before: days before the first day of the period (1–365)'],
            'fee_due_days' => ['type' => 'integer', 'description' => 'days until an invoice of the membership fee is due (0–365); left out: the setting of the invoices'],
            'joining_fee_due_days' => ['type' => 'integer', 'description' => 'days until the invoice of the joining fee is due (0–365); left out: the setting of the invoices'],
            'first_period' => ['type' => 'string', 'description' => 'joining in the middle of a shorter period (not yearly): months = by months from the month of joining (default), full = the full first period', 'enum' => ['months', 'full']],
            'fee_approval' => ['type' => 'boolean', 'description' => 'the invoices Kasmin makes by itself (fee_run start or before) wait for the approvers (default true); false: made and sent at once'],
            'nonpayment_end_days' => ['type' => 'integer', 'description' => 'The membership ends this many days after the last reminder of an unpaid invoice of its fee, always after approval (automation membership_nonpayment); 1–365, 0 or left out = off'],
        ];
    }
}
