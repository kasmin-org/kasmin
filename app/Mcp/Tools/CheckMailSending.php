<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('check_mail_sending')]
#[Description('Checks direct delivery of mails again: port 25, the name of the server (PTR), MX, SPF, DKIM and DMARC, each with what was found and the DNS record as it should be. Sends no mail and takes up to 20 seconds. When the DKIM record is right, Kasmin signs its mails from then on. Refused while the mails go through a mail server.')]
class CheckMailSending extends ApiTool
{
    public const ENDPOINT = ['POST', '/mail-sender/check'];

    protected string $scope = 'mail:write';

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
