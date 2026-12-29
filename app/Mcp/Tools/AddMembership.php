<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('add_membership')]
#[Description('Gives a person a membership of a membership type from a date (default today). A person has at most one membership on any day, whatever its type: a membership of another type that runs on starts_on ends the day before (change of the type); the same type again, or a membership that begins on or after starts_on, is refused. A type with a fee leads to membership invoices when the automation for them runs. No joining fee unless the human asks for one: then charge_joining_fee true (the fee of the type) or joining_fee; members taken over from another system have joined before and owe none. A change of the type (a lasting membership runs on the day before starts_on) never owes one.')]
class AddMembership extends ApiTool
{
    public const ENDPOINT = ['POST', '/people/{person}/memberships'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        // An assistant often enters members who joined long ago: the joining fee only when it is asked for.
        if (! array_key_exists('joining_fee', $args) && ($args['charge_joining_fee'] ?? false) !== true) {
            $args['joining_fee'] = 0;
        }
        unset($args['charge_joining_fee']);

        return $this->callEndpoint($args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
            'type' => $schema->string()->description('id or exact name of the membership type, see list_membership_types')->required(),
            'starts_on' => $schema->string()->description('first day YYYY-MM-DD, default today'),
            'ends_on' => $schema->string()->description('last day YYYY-MM-DD'),
            'charge_joining_fee' => $schema->boolean()->description('true: the membership owes the joining fee of its type (only when the human asks for it; default: none)'),
            'joining_fee' => $schema->number()->description('a joining fee of its own this membership owes (only when the human asks for it); ignored on a change of the type, which owes none'),
            'joining_fee_installments' => $schema->integer()->description('in how many yearly runs; default: the one of the type'),
            'fee_paid_until' => $schema->integer()->description('for a member taken over from another system: the last year whose fee was paid there (1900 to next year); the fee runs leave this year and every earlier one out, also instalments of a joining fee of those years'),
        ];
    }
}
