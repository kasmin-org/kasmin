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

#[Name('lock_login')]
#[Description('Emergency action: locks the login of a person for now, e.g. when somebody else got into the mailbox of the person. Ends at once all its sessions, links in mails, login codes, approval links and API tokens; the reason is required and kept in the audit log. The own login and the last administrator who can log in are refused. A token for AI assistants needs the permission approvals:decide in addition to logins:write (in the REST API as well). Never lock on your own: only on the explicit wish of the human, after showing the person.')]
#[IsDestructive]
class LockLogin extends ApiTool
{
    public const ENDPOINT = ['POST', '/people/{person}/login/lock'];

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
            'reason' => $schema->string()->description('why the login is locked, at most 500 characters (audit log)')->required(),
        ];
    }
}
