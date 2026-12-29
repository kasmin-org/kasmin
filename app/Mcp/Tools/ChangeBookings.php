<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('change_bookings')]
#[Description('Changes the cost centre or an account of booked income and expense lines of many bookings at once (at most 500), as "Change several" in the journal; a reason is kept at every booking for good. Amount, date, text and the money side never change. Bookings in a closed period, reversed ones, counter-bookings, bookings Kasmin makes by its rules and lines of an event (they keep the cost centre of the series of the event) stay as they are and are named per reason. Always call it with dry_run true first, show the human what changes and what not, and call it again without dry_run only after their approval.')]
#[IsDestructive]
class ChangeBookings extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/bookings/change'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'bookings' => $schema->array()->items($schema->integer())->description('ids of the bookings (from list_bookings), at most 500')->required(),
            'cost_center' => $schema->string()->description('the new cost centre of the income and expense lines: id or exact name (only while cost centres are used)'),
            'account_from' => $schema->string()->description('the income or expense account to replace: id, exact name or account number (with account_to)'),
            'account_to' => $schema->string()->description('the active account of the same type that replaces it (with account_from)'),
            'reason' => $schema->string()->description('why, kept at every booking, e.g. "wrong cost centre"')->required(),
            'dry_run' => $schema->boolean()->description('true: only what would change, nothing is changed'),
        ];
    }
}
