<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_membership_type')]
#[Description('Changes the name, whether the type pays a fee, the yearly fee, the income account and cost centre the fee is booked on, the joining fee, the fee of the year of joining, the fee interval with when its invoices are made and the payment terms, after how many days an unpaid fee ends the membership, its duration (year: open-ended; event: for the duration of an event) and the text of the consent of a membership type.')]
class UpdateMembershipType extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/membership-types/{type}'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->withRecord($this->args($request), 'type');
        $path = '/membership-types/'.rawurlencode((string) ($args['type'] ?? ''));
        unset($args['type']);

        return $this->call('PATCH', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description('id or exact name of the membership type, see list_membership_types')->required(),
            'name' => $schema->string()->description('new name, unique among the membership types'),
            'pays_fee' => $schema->boolean()->description('membership fee: whether members of this type pay a fee (open-ended types: one per calendar year in the yearly run)'),
            'fee' => $schema->number()->description('yearly fee in the invoice currency'),
            'revenue_account' => $schema->string()->description('income account the fees are booked on: id or exact name; every type has one – a new type without it gets Membership fees, and it cannot be emptied (an empty value is left out, the account stays)'),
            'cost_center' => $schema->string()->description('cost centre the fees are booked on, also as an instalment of an event: id or exact name (empty: the one of the event)'),
            'joining_fee' => $schema->number()->description('joining fee new memberships of this type owe, independent of pays_fee; its invoice is made at once when somebody joins; 0 = none'),
            'joining_fee_installments' => $schema->integer()->description('in how many instalments the joining fee is charged (1–20, default 1): the first when joining, one more with the first membership fee of each following year'),
            'first_year' => $schema->string()->enum(['full', 'cutoff', 'monthly', 'none'])->description('fee in the year of joining (yearly interval only): full; cutoff = first_year_percent from the day first_year_from; monthly = the months from the month of joining; none = from the next full year'),
            'first_year_from' => $schema->string()->description('for cutoff: day of the year MM-DD, e.g. 07-01'),
            'first_year_percent' => $schema->integer()->description('for cutoff: share in percent, e.g. 50'),
            'validity' => $schema->string()->enum(['year', 'event'])->description('duration of the type – year: open-ended, runs until it is ended; with a membership fee one fee per calendar year in the yearly run (default); event: for the duration of an event – people become members when they register in a role that names the type, never in the yearly run, no joining fee; fixed once the type has memberships'),
            'consent_text' => $schema->string()->description('for validity event: the text people consent to when they register; empty = the standard text'),
            'fee_interval' => $schema->string()->enum(['month', 'quarter', 'half_year', 'year'])->description('the period one fee is for (default year); the fee is per period, every period has an invoice of its own; periods follow the calendar; a type whose fee is an instalment of an event that has not ended stays yearly'),
            'fee_run' => $schema->string()->enum(['manual', 'start', 'before'])->description('when the invoices of a period are made: manual = the run of a chosen year by hand (yearly only, default); start = by Kasmin on the first day of the period; before = fee_run_days before it'),
            'fee_run_days' => $schema->integer()->description('for fee_run before: days before the first day of the period (1–365)'),
            'fee_due_days' => $schema->integer()->description('days until an invoice of the membership fee is due (0–365); left out: unchanged (an empty value cannot be sent here; REST null = the setting of the invoices)'),
            'joining_fee_due_days' => $schema->integer()->description('days until the invoice of the joining fee is due (0–365); left out: unchanged (an empty value cannot be sent here; REST null = the setting of the invoices)'),
            'nonpayment_end_days' => $schema->integer()->description('package 18: the membership ends this many days after the last reminder of an unpaid invoice of its fee, always after approval (automation membership_nonpayment); 1–365, 0 = off; left out: unchanged'),
            'first_period' => $schema->string()->enum(['months', 'full'])->description('joining in the middle of a shorter period (not yearly): months = by months from the month of joining (default), full = the full first period'),
            'fee_approval' => $schema->boolean()->description('the invoices Kasmin makes by itself (fee_run start or before) wait for the approvers (default true); false: made and sent at once'),
        ];
    }
}
