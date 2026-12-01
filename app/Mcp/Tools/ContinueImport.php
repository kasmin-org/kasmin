<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('continue_import')]
#[Description('Goes on with an import batch that is still running (import_people answered status "running": a long import works in blocks within the time limit of a request). Answers status and stats (done of rows); call again while it is running – the cron job also goes on by itself every minute.')]
class ContinueImport extends ApiTool
{
    public const ENDPOINT = ['POST', '/imports/{batch}/continue'];

    protected string $scope = 'import:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/imports/'.rawurlencode((string) ($args['id'] ?? '')).'/continue';
        unset($args['id']);

        return $this->call('POST', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('batch id')->required(),
        ];
    }
}
