<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('end_memberships')]
#[Description('"End membership on …" for several people at once: every membership that still runs on ends_on (of one type, or of all types) gets that day as its last day. Memberships that begin later are left alone and counted. Nothing is deleted.')]
class EndMemberships extends ApiTool
{
    public const ENDPOINT = ['POST', '/memberships/end'];

    protected string $scope = 'people:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'people' => $schema->array()->items($schema->string())->description('person ids')->required(),
            'ends_on' => $schema->string()->description('last day YYYY-MM-DD')->required(),
            'type' => $schema->string()->description('id or exact name of the membership type; leave out for all types'),
        ];
    }
}
