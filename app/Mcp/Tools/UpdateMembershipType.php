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
#[Description('Changes the name, whether the type pays a fee, the yearly fee, the income account and cost centre the fee is booked on, the joining fee, the fee of the year of joining, its duration (year: open-ended; event: for the duration of an event) and the text of the consent of a membership type.')]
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
            'joining_fee' => $schema->number()->description('joining fee new memberships of this type owe, charged with the yearly membership fees; 0 = none'),
            'joining_fee_installments' => $schema->integer()->description('in how many yearly runs the joining fee is charged (1–20, default 1)'),
            'first_year' => $schema->string()->enum(['full', 'cutoff', 'monthly'])->description('fee in the year of joining: full; cutoff = first_year_percent from the day first_year_from; monthly = the months from the month of joining'),
            'first_year_from' => $schema->string()->description('for cutoff: day of the year MM-DD, e.g. 07-01'),
            'first_year_percent' => $schema->integer()->description('for cutoff: share in percent, e.g. 50'),
            'validity' => $schema->string()->enum(['year', 'event'])->description('duration of the type – year: open-ended, runs until it is ended; with a membership fee one fee per calendar year in the yearly run (default); event: for the duration of an event – people become members when they register in a role that names the type, never in the yearly run, no joining fee; fixed once the type has memberships'),
            'consent_text' => $schema->string()->description('for validity event: the text people consent to when they register; empty = the standard text'),
        ];
    }
}
