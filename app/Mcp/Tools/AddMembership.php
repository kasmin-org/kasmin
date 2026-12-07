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
#[Description('Gives a person a membership of a membership type from a date (default today). A person has at most one membership on any day, whatever its type: a membership of another type that runs on starts_on ends the day before (change of the type); the same type again, or a membership that begins on or after starts_on, is refused. A type with a fee leads to membership invoices when the automation for them runs; a new membership owes the joining fee of its type unless joining_fee says otherwise; a change of the type (an open-ended membership runs on the day before starts_on) owes none.')]
class AddMembership extends ApiTool
{
    public const ENDPOINT = ['POST', '/people/{person}/memberships'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
            'type' => $schema->string()->description('id or exact name of the membership type, see list_membership_types')->required(),
            'starts_on' => $schema->string()->description('first day YYYY-MM-DD, default today'),
            'ends_on' => $schema->string()->description('last day YYYY-MM-DD'),
            'joining_fee' => $schema->number()->description('joining fee this membership owes; default: the one of the type, 0 = none (e.g. somebody who joins again); ignored on a change of the type, which owes none'),
            'joining_fee_installments' => $schema->integer()->description('in how many yearly runs; default: the one of the type'),
        ];
    }
}
