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

#[IsReadOnly]
#[Name('get_emergency_contacts')]
#[Description('The emergency contacts of a person: "all" as on its safety sheet (its legal guardian first, then the further contacts of the person – e.g. the other legal guardian – and those its legal guardian entered) and "own", the further contacts the person entered itself (they apply to it and to its children). Safety data: also needs health:read and the switch "Health and safety data" of the token, and is refused while the organisation does not allow AI processing of all data.')]
class GetEmergencyContacts extends ApiTool
{
    public const ENDPOINT = ['GET', '/people/{person}/emergency-contacts'];

    protected string $scope = 'people:read';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);

        return $this->call('GET', '/people/'.rawurlencode((string) ($args['person'] ?? '')).'/emergency-contacts');
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
        ];
    }
}
