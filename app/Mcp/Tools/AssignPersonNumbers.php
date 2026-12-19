<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('assign_person_numbers')]
#[Description('Gives out the next numbers of an automatic number field (e.g. member number) to the given people, or to everybody without one (by the mode of the field: with year_membership everybody with an open-ended membership, with any_membership everybody with any membership). Numbers are never given twice; people who have one keep it. Also for a date field with one of these two modes (e.g. the day of joining): empty dates get the first day of the first membership.')]
class AssignPersonNumbers extends ApiTool
{
    public const ENDPOINT = ['POST', '/person-fields/{field}/numbers'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'field'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'field' => $schema->string()->description('id or exact name of the automatic number field, or of a date field with auto_assign year_membership or any_membership')->required(),
            'people' => $schema->array()->items($schema->string())->description('person ids; without: everybody without a number or date'),
        ];
    }
}
