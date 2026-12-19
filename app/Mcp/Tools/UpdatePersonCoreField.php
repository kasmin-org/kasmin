<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_person_core_field')]
#[Description('Changes a fixed field of a person: its name, help text, place in the order, section, whether the administration and the portal show it, and whether it is required. Its type stays; it cannot be deleted. Names and e-mail address are always shown.')]
class UpdatePersonCoreField extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/person-core-fields/{key}'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->description('first_name, last_name, birth_date, gender, email, mobile, address or country')->required(),
            'name' => $schema->string()->description('own name; empty: the standard name'),
            'help' => $schema->string()->description('help text shown below the field where somebody fills it in; empty: none'),
            'sort' => $schema->integer()->description('place in the order (the same scale as the own fields)'),
            'section' => $schema->string()->description('section id or exact name; empty: none'),
            'shown_in_admin' => $schema->boolean()->description('shown in the form and the view of a person'),
            'portal' => $schema->string()->description('visible or hidden'),
            'required' => $schema->boolean()->description('required wherever it is shown'),
        ];
    }
}
