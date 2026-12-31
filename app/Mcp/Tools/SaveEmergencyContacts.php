<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('save_emergency_contacts')]
#[Description('Replaces the further emergency contacts a person entered (at most 10; an empty list removes them). They apply to the person and to its children; the legal guardian of a child is its emergency contact anyway and is not entered here, the other legal guardian is (name, relation, phone, optional email). Health data: also needs health:write and the switch "Health data" of the token, and is refused while the organisation does not allow AI processing of all data.')]
class SaveEmergencyContacts extends ApiTool
{
    public const ENDPOINT = ['PUT', '/people/{person}/emergency-contacts'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/people/'.rawurlencode((string) ($args['person'] ?? '')).'/emergency-contacts';

        // Without "contacts" the call is refused like the REST call (an empty list removes them; a forgotten one must not).
        return $this->call('PUT', $path, array_key_exists('contacts', $args) ? ['contacts' => $args['contacts']] : []);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
            'contacts' => $schema->array()->items($schema->object([
                'name' => $schema->string()->required(), 'relation' => $schema->string(), 'phone' => $schema->string()->description('digits, spaces and / ( ) - . , a + only at the beginning')->required(), 'email' => $schema->string(), 'note' => $schema->string(),
            ]))->description('the further contacts in their order')->required(),
        ];
    }
}
