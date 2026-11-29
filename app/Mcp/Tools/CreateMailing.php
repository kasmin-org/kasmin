<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_mailing')]
#[Description('Creates the draft of a mailing. Nothing is sent. newsletter: true sends it only to the people subscribed to the newsletter (without groups, event or people: to all of them), each to themselves, with a link to unsubscribe.')]
class CreateMailing extends ApiTool
{
    public const ENDPOINT = ['POST', '/mailings'];

    protected string $scope = 'mail:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/mailings';

        return $this->call('POST', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('name')->required(),
            'template' => $schema->string()->description('id or exact name of the mail template, see list_mail_templates')->required(),
            'event' => $schema->string()->description('event id'),
            'groups' => $schema->array()->description('group ids'),
            'people' => $schema->array()->description('person ids'),
            'statuses' => $schema->array()->description('participation statuses'),
            'routing' => $schema->string()->description('guardians, person or both'),
            'newsletter' => $schema->boolean()->description('a newsletter: only to subscribed people (needs the newsletter switched on)'),
        ];
    }
}
