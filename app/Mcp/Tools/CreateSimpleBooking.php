<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_simple_booking')]
#[Description('Books income, an expense or money between own money accounts without debit and credit, as "Income or expense" in the admin interface; Kasmin makes the two lines. The usual way to book a receipt; create_booking is for a booking with several lines (a loan, a receipt split over several accounts). The date must be in an open period. Bookings are not deleted, only reversed: show the human kind, amount, account, money account and date first.')]
class CreateSimpleBooking extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/bookings/simple'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->description('income, expense or transfer (money between own money accounts, e.g. from the bank to the cash box)')->required(),
            'amount' => $schema->number()->description('amount in the currency of the installation, above 0, at most two decimals')->required(),
            'account' => $schema->string()->description('what it was for: an active income account (income) or expense account (expense) – id, exact name or account number; for a transfer the bank or cash account the money goes to')->required(),
            'money_account' => $schema->string()->description('the bank or cash account the money came in on or went out of (for a transfer the one it comes from): id, exact name, or "bank" or "cash"')->required(),
            'cost_center' => $schema->string()->description('income and expenses only, while cost centres are used: id or exact name (default the standard cost centre)'),
            'date' => $schema->string()->description('date YYYY-MM-DD in an open period')->required(),
            'text' => $schema->string()->description('text of the booking, e.g. "Donation at the summer party"')->required(),
            'receipt' => $schema->string()->description('receipt number'),
        ];
    }
}
