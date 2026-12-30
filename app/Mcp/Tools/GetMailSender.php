<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_mail_sender')]
#[Description('Who sends the mails of the installation: from name and address, reply-to and the name of the mail account, whether they go through a mail server or directly to the recipients, and for direct delivery what the last checks found (port 25, server name, SPF, DKIM, DMARC). Read only: the sender is part of the mail account, which only an administrator changes in the admin interface. Passwords and keys are never part of an answer.')]
#[IsReadOnly]
class GetMailSender extends ApiTool
{
    public const ENDPOINT = ['GET', '/mail-sender'];

    protected string $scope = 'mail:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
        ];
    }
}
