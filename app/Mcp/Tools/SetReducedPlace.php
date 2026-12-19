<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('set_reduced_place')]
#[Description('Sets the price of a single participation by hand, with the reason, e.g. for a family that cannot pay the full price; 0 is a free place. Draft invoices are calculated anew, invoices already issued stay as they are. Without price (clear) the normal price counts again. Ask the human first.')]
class SetReducedPlace extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/participations/{participation}'];

    protected string $scope = 'events:write';

    protected array $alsoNeeds = ['finance:write'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['price']), ['participation' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('participation id from list_participants')->required(),
            'price' => $schema->number()->description('the price of this place in euros'),
            'price_reason' => $schema->string()->description('the reason; needed with price, shown in the admin interface only'),
            'clear' => $schema->array()->items($schema->string()->enum(['price']))->description('price: the normal price counts again'),
        ];
    }
}
