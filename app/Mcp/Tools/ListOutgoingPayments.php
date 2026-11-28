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

#[Name('list_outgoing_payments')]
#[Description('Outgoing lines of the imported bank statements, the newest first: date, amount, payee, IBAN (masked), reference, bank account, status (unmatched, suggested, matched, ignored), how it was matched, the bookings it confirms and the suggested ones. A payout counts as paid when it is triggered; a matched line only confirms its booking. In pages; meta has total, page and last_page.')]
#[IsReadOnly]
class ListOutgoingPayments extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/outgoing-payments'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->description('unmatched, suggested, matched, ignored, or open (unmatched and suggested)'),
            'account' => $schema->string()->description('id or exact name of a bank account'),
            'from' => $schema->string()->description('first day YYYY-MM-DD'),
            'to' => $schema->string()->description('last day YYYY-MM-DD'),
            'page' => $schema->integer()->description('page number'),
            'per_page' => $schema->integer()->description('entries per page, up to 200 (default 50)'),
        ];
    }
}
