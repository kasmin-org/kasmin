<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('set_payer')]
#[Description('Chooses which of the legal guardians of a child pays for it: the invoices for the child go to this person (one invoice per paying person and instalment of an event, never split) and so do its credits. The payer must be a running legal guardian of the child. Families are not stored: everybody linked through legal guardians is one family.')]
class SetPayer extends ApiTool
{
    public const ENDPOINT = ['PUT', '/people/{person}/payer'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/people/'.rawurlencode((string) ($args['person'] ?? '')).'/payer';
        unset($args['person']);

        return $this->call('PUT', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id of the child')->required(),
            'payer' => $schema->string()->description('person id of the legal guardian who pays')->required(),
        ];
    }
}
