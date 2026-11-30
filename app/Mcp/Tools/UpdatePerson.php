<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_person')]
#[Description('Changes the name, date of birth, gender or address of a person; only the fields that are sent change. Contact data, legal guardians, the paying legal guardian, emergency contacts and groups have their own tools. A changed date of birth has effect on age limits, guardianships and prices.')]
class UpdatePerson extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/people/{person}'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['birth_date', 'gender', 'street', 'postal_code', 'city', 'country']), ['person' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('person id')->required(),
            'first_name' => $schema->string()->description('first name'),
            'last_name' => $schema->string()->description('last name'),
            'birth_date' => $schema->string()->description('date of birth YYYY-MM-DD'),
            'gender' => $schema->string()->description('gender'),
            'street' => $schema->string()->description('street and number'),
            'postal_code' => $schema->string()->description('postal code'),
            'city' => $schema->string()->description('city'),
            'country' => $schema->string()->description('country, two letters (ISO 3166), e.g. AT'),
            'postal_mail' => $schema->boolean()->description('by post: letters (print queue) instead of mails, e.g. for people without e-mail'),
            'clear' => $schema->array()->items($schema->string())->description('names of fields to empty: birth_date, gender, street, postal_code, city, country'),
        ];
    }
}
