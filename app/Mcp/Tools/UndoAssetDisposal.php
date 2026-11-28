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

#[Name('undo_asset_disposal')]
#[Description('Undoes the disposal of a fixed asset while the period of the disposal is open: its bookings are reversed and the asset is depreciated again at the closing.')]
#[IsDestructive]
class UndoAssetDisposal extends ApiTool
{
    public const ENDPOINT = ['POST', '/accounting/assets/{asset}/undo-disposal'];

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
