<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_fixed_asset')]
#[Description('Deletes a fixed asset entered by mistake, only while nothing is booked for it and it does not come from a supplier invoice; a booking of the acquisition that Kasmin typed in is reversed.')]
#[IsDestructive]
class DeleteFixedAsset extends ApiTool
{
    public const ENDPOINT = ['DELETE', '/accounting/assets/{asset}'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'asset' => $schema->integer()->description('id of the asset')->required(),
        ];
    }
}
