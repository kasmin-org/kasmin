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
#[Description('Makes a person a legal guardian of another person. The highest number of legal guardians per child (setting max_guardians, no exception per child) and the age at which guardianships end apply; the first legal guardian pays for the child until set_payer chooses another one. Refused while children and legal guardians are not used (setting use_children). Everybody linked through legal guardians is one family (no family records).')]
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
