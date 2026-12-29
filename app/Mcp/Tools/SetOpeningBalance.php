<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('set_opening_balance')]
#[Description('Books the opening balance sheet while the first period is open: values maps the key of a line (from get_opening_balance) to its amount on the start day; lines not sent keep theirs. Kasmin books only the difference as one booking of the kind opening on the start day; a difference between assets and liabilities goes to the general fund. First call it with preview true and show the human the totals and the difference; book (preview false) only after the human agreed.')]
class SetOpeningBalance extends ApiTool
{
    public const ENDPOINT = ['PUT', '/accounting/opening-balance'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'values' => $schema->object()->description('key of a line => amount in the currency of the installation, e.g. {"a12": 6000, "f1": 5200.50}')->required(),
            'preview' => $schema->boolean()->description('true: nothing is booked, the answer shows the totals and the difference that would go to the general fund'),
        ];
    }
}
