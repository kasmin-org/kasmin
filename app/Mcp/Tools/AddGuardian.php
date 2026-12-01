<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('add_guardian')]
#[Description('Makes a person the legal guardian of a person that has none. Every child has exactly one legal guardian, who registers, pays and sees the child in the portal; while it has one this is refused – use change_guardian. The other legal guardian (in real life) is an emergency contact of the child (save_emergency_contacts). Not for people of the age at which guardianships end; refused while children and legal guardians are not used (setting use_children). A family is a legal guardian and its children (sibling discount, mails once per family).')]
class AddGuardian extends ApiTool
{
    public const ENDPOINT = ['POST', '/people/{person}/guardians'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/people/'.rawurlencode((string) ($args['person'] ?? '')).'/guardians';
        unset($args['person']);

        return $this->call('POST', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id of the child')->required(),
            'guardian' => $schema->string()->description('person id of the legal guardian')->required(),
        ];
    }
}
