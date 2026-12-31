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
#[Description('Creates a person (optionally a child with its legal guardian, who gets its own record and login; every child has exactly one legal guardian, a second one given as guardian2_… becomes an emergency contact of the child), with groups and a membership (type, first and last day; no joining fee). Recorded as an import batch of the source "api" that can be rolled back; search_people with source "api" and the source_id finds the person again. For many people use import_preview and import_people.')]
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
            'gender' => $schema->string()->enum(['female', 'male', 'diverse', 'unspecified'])->description('gender'),
            'source_id' => $schema->string()->description('the id of the person in the old system: a second call with it updates instead of creating again'),
            'groups' => $schema->string()->description('names of groups filled by hand, divided by commas (a missing group is created)'),
            'membership_type' => $schema->string()->description('id or exact name of a membership type, see list_membership_types'),
            'membership_start' => $schema->string()->description('first day of the membership YYYY-MM-DD (default today)'),
            'membership_end' => $schema->string()->description('last day of the membership YYYY-MM-DD'),
            'memberships' => $schema->string()->description('a history instead: "type:first day:last day;…"'),
            'fee_paid_until' => $schema->integer()->description('the last year whose membership fee was paid in the old system (1900 to next year): the fee runs leave it and every earlier year out'),
            'notes' => $schema->string()->description('notes of the administration'),
            'email' => $schema->string()->description('the one e-mail address of the person (adults): login, information, invoices; one person per address'),
            'mobile' => $schema->string()->description('the one mobile number of the person: digits, spaces and / ( ) - . , a + only at the beginning'),
            'guardian1_first_name' => $schema->string()->description('legal guardian of a child, first name'),
            'guardian1_last_name' => $schema->string()->description('legal guardian, last name'),
            'guardian1_email' => $schema->string()->description('legal guardian, e-mail'),
            'guardian1_mobile' => $schema->string()->description('legal guardian, mobile number (as mobile)'),
            'guardian2_first_name' => $schema->string()->description('second legal guardian of the row, first name: becomes an emergency contact of the child, without access'),
            'guardian2_last_name' => $schema->string()->description('second legal guardian, last name'),
            'guardian2_email' => $schema->string()->description('second legal guardian, e-mail'),
            'guardian2_mobile' => $schema->string()->description('second legal guardian, phone number of the emergency contact (as mobile)'),
            'street' => $schema->string()->description('street and number'),
            'postal_code' => $schema->string()->description('postcode'),
            'city' => $schema->string()->description('city'),
            'country' => $schema->string()->description('country, a valid ISO 3166-1 alpha-2 code, e.g. AT'),
            'fields' => $schema->object()->description('custom fields: field id or exact name => value (as set_person_field_values); a field needs the scope of its area'),
            'postal_mail' => $schema->boolean()->description('by post: letters instead of mails; without it, a new adult without e-mail gets letters'),
        ];
    }
}
