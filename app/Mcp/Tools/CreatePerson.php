<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_person')]
#[Description('Creates a person (optionally a child with its legal guardian, who gets its own record and login; every child has exactly one legal guardian, a second one given as guardian2_… becomes an emergency contact of the child). Recorded as an import batch that can be rolled back.')]
class CreatePerson extends ApiTool
{
    public const ENDPOINT = ['POST', '/people'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/people';

        return $this->call('POST', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'first_name' => $schema->string()->description('first name')->required(),
            'last_name' => $schema->string()->description('last name')->required(),
            'birth_date' => $schema->string()->description('date of birth YYYY-MM-DD'),
            'email' => $schema->string()->description('the one e-mail address of the person (adults): login, information, invoices; one person per address'),
            'mobile' => $schema->string()->description('the one mobile number of the person'),
            'guardian1_first_name' => $schema->string()->description('legal guardian of a child, first name'),
            'guardian1_last_name' => $schema->string()->description('legal guardian, last name'),
            'guardian1_email' => $schema->string()->description('legal guardian, e-mail'),
            'guardian1_mobile' => $schema->string()->description('legal guardian, mobile number'),
            'guardian2_first_name' => $schema->string()->description('second legal guardian of the row, first name: becomes an emergency contact of the child, without access'),
            'guardian2_last_name' => $schema->string()->description('second legal guardian, last name'),
            'guardian2_email' => $schema->string()->description('second legal guardian, e-mail'),
            'guardian2_mobile' => $schema->string()->description('second legal guardian, phone number of the emergency contact'),
            'street' => $schema->string()->description('street and number'),
            'postal_code' => $schema->string()->description('postcode'),
            'city' => $schema->string()->description('city'),
            'country' => $schema->string()->description('country, a valid ISO 3166-1 alpha-2 code, e.g. AT'),
            'fields' => $schema->object()->description('custom fields: field id or exact name => value (as set_person_field_values); a field needs the scope of its area'),
            'postal_mail' => $schema->boolean()->description('by post: letters instead of mails; without it, a new adult without e-mail gets letters'),
        ];
    }
}
