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

#[Name('find_places')]
#[Description('Finds the places of a postal code, or the postal codes of a place, in Austria, Germany, Switzerland and Liechtenstein, to complete an address. An address with a place that is not in the list is not wrong: never change what a person gave without asking the human.')]
#[IsReadOnly]
class FindPlaces extends ApiTool
{
    public const ENDPOINT = ['GET', '/places'];

    protected string $scope = 'people:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'country' => $schema->string()->enum(['AT', 'CH', 'DE', 'LI'])->description('default: the country of the organisation'),
            'postal_code' => $schema->string()->description('a complete postal code; together with city also its beginning'),
            'city' => $schema->string()->description('the beginning of the name of the place, at least two letters'),
        ];
    }
}
