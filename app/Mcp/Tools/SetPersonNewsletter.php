<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('set_person_newsletter')]
#[Description('Subscribes a person to the newsletter or unsubscribes it; saved as consent with the source api and in the audit log. Subscribe only with the consent of the person (ask the human); unsubscribing is always possible.')]
class SetPersonNewsletter extends ApiTool
{
    public const ENDPOINT = ['PUT', '/people/{person}/newsletter'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
            'subscribed' => $schema->boolean()->description('true = subscribe, false = unsubscribe')->required(),
        ];
    }
}
