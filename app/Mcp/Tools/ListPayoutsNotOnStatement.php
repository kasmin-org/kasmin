<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_payouts_not_on_statement')]
#[Description('Payouts (expense claims, supplier invoices, refunds, advances) and typed bookings that took money out of a bank account up to the last imported line of its statements, but that no line confirms – e.g. a SEPA file never uploaded or a transfer refused. Payouts of the last days may still be on their way (days_before_last_line).')]
#[IsReadOnly]
class ListPayoutsNotOnStatement extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/outgoing-payments/not-on-statement'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'account' => $schema->string()->description('id or exact name of a bank account (default all)'),
        ];
    }
}
