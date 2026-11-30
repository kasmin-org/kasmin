<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('apply_to_recurrence')]
#[Description('Carries details of one date over to the following dates (scope following) or to all dates (scope all): fields as get_event names them (title, location, description …; "time" for time of day and length) or ["*"] for all details; configuration true also copies roles, prices, payment plan, questions, rounds, documents and flat rates, only to dates nobody is registered for. Cancelled and finished dates stay. Change the date with update_event first; dry_run shows the dates.')]
class ApplyToRecurrence extends ApiTool
{
    public const ENDPOINT = ['POST', '/recurrences/{recurrence}/apply'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['recurrence' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('id of the recurrence')->required(),
            'event' => $schema->string()->description('id of the date whose details are carried over')->required(),
            'scope' => $schema->string()->description('following or all')->required(),
            'fields' => $schema->array()->items($schema->string())->description('the fields to carry over, or ["*"] for all details'),
            'configuration' => $schema->boolean()->description('also roles, prices, payment plan, questions, rounds, documents and flat rates (dates without registrations only)'),
            'dry_run' => $schema->boolean()->description('true: only show which dates would change'),
        ];
    }
}
