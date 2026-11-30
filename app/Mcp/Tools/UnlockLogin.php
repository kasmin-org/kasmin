<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('unlock_login')]
#[Description('Lifts the emergency lock of the login of a person; the person logs in again with a new login link or code (links and tokens that ended with the lock stay invalid). In the audit log, with an optional note. A token for AI assistants needs the permission approvals:decide in addition to logins:write (in the REST API as well); only on the explicit wish of the human.')]
class UnlockLogin extends ApiTool
{
    public const ENDPOINT = ['POST', '/people/{person}/login/unlock'];

    protected string $scope = 'logins:write';

    protected array $alsoNeeds = ['approvals:decide'];

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'person' => $schema->string()->description('person id')->required(),
            'note' => $schema->string()->description('note for the audit log, at most 500 characters'),
        ];
    }
}
