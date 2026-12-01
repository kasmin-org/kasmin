<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('change_guardian')]
#[Description('Changes the legal guardian of a child (every child has exactly one; only the administration changes it). The old guardianship ends yesterday, the new one runs from today: the child and its future invoices go to the new legal guardian, issued invoices stay with the old one. Recorded in the audit log. Ask the human first. The other legal guardian (in real life) is an emergency contact of the child (save_emergency_contacts), never a second legal guardian.')]
class ChangeGuardian extends ApiTool
{
    public const ENDPOINT = ['PUT', '/people/{person}/guardian'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/people/'.rawurlencode((string) ($args['person'] ?? '')).'/guardian';
        unset($args['person']);

        return $this->call('PUT', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id of the child')->required(),
            'guardian' => $schema->string()->description('person id of the new legal guardian')->required(),
        ];
    }
}
