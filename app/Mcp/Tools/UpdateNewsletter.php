<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_newsletter')]
#[Description('Switches the newsletter on or off and links its sign-up form (an active public form of the kind newsletter, see list_public_forms); ask: whether other public forms ask for the newsletter. Switching on without such a form is refused.')]
class UpdateNewsletter extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/newsletter'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'enabled' => $schema->boolean()->description('newsletter on or off'),
            'form' => $schema->integer()->description('id of the public form of the kind newsletter for the sign-up'),
            'ask' => $schema->boolean()->description('whether other public forms ask for the newsletter'),
        ];
    }
}
