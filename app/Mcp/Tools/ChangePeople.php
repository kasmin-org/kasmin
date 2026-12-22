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

#[Name('change_people')]
#[Description('Changes several people at once (up to 200), as "Change" in the list of people: postal_mail (letters instead of mails) and custom fields of the kinds text, number, date and choice of the area people (not unique ones, not automatic numbers). What is not named stays as it is. Call it first with dry_run true and show the human how many change and who does not (refused, with the reason); then without dry_run after their approval.')]
#[IsDestructive]
class ChangePeople extends ApiTool
{
    public const ENDPOINT = ['POST', '/people/change'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'people' => $schema->array()->items($schema->string())->description('person ids (1 to 200), e.g. from search_people')->required(),
            'postal_mail' => $schema->boolean()->description('letters instead of mails (only while letters by post are used)'),
            'fields' => $schema->object()->description('custom fields: id, internal key or exact name => value (see list_person_fields; a choice by its id or label); null empties one that is not required'),
            'dry_run' => $schema->boolean()->description('true: only say what would happen'),
        ];
    }
}
