<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('ignore_payment')]
#[Description('Removes an incoming payment of the bank import that is no payment of this account (e.g. imported from the wrong statement, or money the bank sent back), as "Ignore" in the admin interface: only payments not assigned yet (match unmatched or suggested). Its booking on Unclear payments is booked back. Importing the statement again brings it back. Show the human the payment first and act only after their approval.')]
class IgnorePayment extends ApiTool
{
    public const ENDPOINT = ['POST', '/payments/{payment}/ignore'];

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
        ];
    }
}
