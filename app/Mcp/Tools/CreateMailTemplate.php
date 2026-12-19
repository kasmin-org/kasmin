<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use App\Models\MailTemplate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_mail_template')]
#[Description('Creates a mail template for mailings, automations and forms. The group decides which placeholders it has; the text is checked against them. Nothing is sent. Look at an existing template first (get_mail_template) for the placeholders, check the result with preview_mail_template and show it to the human.')]
class CreateMailTemplate extends ApiTool
{
    public const ENDPOINT = ['POST', '/mail-templates'];

    protected string $scope = 'mail:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('name, unique')->required(),
            'group' => $schema->string()->enum(MailTemplate::GROUPS)->description('what the mail is about (default general): a mailing can use general and newsletter, with an event also event'),
            'audience' => $schema->string()->enum(['guardians', 'person', 'both'])->description('who gets a mail about a child (default guardians)'),
            'subject' => $schema->string()->description('subject')->required(),
            'html' => $schema->string()->description('text of the mail as HTML with placeholders; Kasmin adds logo, colours and the footer')->required(),
            'text' => $schema->string()->description('plain text part; made from the HTML if empty'),
        ];
    }
}
