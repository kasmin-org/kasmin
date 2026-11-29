<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_person_field')]
#[Description('Deletes a custom field of people with all its values – this cannot be undone. With values it is refused and names how many people have one; then show the human the number and send confirm: true only after their approval. To keep the values, switch the field off with update_person_field (active: false).')]
#[IsDestructive]
class DeletePersonField extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/person-fields/{field}'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->withRecord($this->args($request), 'field'));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'field' => $schema->string()->description('id or exact name of the field')->required(),
            'confirm' => $schema->boolean()->description('true deletes the values of people as well; only after the human approved'),
        ];
    }
}
