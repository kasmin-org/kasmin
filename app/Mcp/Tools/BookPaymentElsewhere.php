<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('book_payment_elsewhere')]
#[Description('Books a payment that is no invoice payment (a donation, a grant, a transfer from an own account) from the account Unclear payments to another account: an income, expense, liability or other asset account, or another own bank or cash account, with a cost centre for income and expenses, a text and a day in an open period. Only for payments that are not assigned yet (match unmatched or suggested) or were booked elsewhere before. Show the human the payment and the account first and act only after their approval.')]
class BookPaymentElsewhere extends ApiTool
{
    public const ENDPOINT = ['POST', '/payments/{payment}/book-elsewhere'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request), ['payment' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('payment id from list_payments')->required(),
            'account' => $schema->string()->description('account: id, exact name or account number (list_accounts)')->required(),
            'cost_center' => $schema->string()->description('cost centre for an income or expense account: id or exact name; default the standard one of the account'),
            'text' => $schema->string()->description('what the payment is, e.g. "Donation of the parish"'),
            'date' => $schema->string()->description('day of the booking (YYYY-MM-DD); default the day of the payment, or today when its period is closed'),
        ];
    }
}
