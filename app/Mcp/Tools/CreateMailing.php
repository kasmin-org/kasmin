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
            'documents' => $schema->array()->items($schema->integer())->description('documents of events to attach (ids from list_event_documents)'),
            'routing' => $schema->string()->description('guardians, person or both'),
            'combine' => $schema->string()->description('or (default): groups and event added up; and: only participants of the event (with the statuses) who are also in one of the groups'),
            'by_email' => $schema->boolean()->description('way e-mail (default true)'),
            'by_post' => $schema->boolean()->description('way post (default true): letters on To print; both on: a mail, else a letter; only post: a letter to everybody with a complete postal address. At least one way; a newsletter only by e-mail'),
            'one_per_family' => $schema->boolean()->description('siblings in one mail (default true): legal guardians with several children among the recipients get one mail; false: one per child'),
            'scheduled_at' => $schema->string()->description('send from, ISO 8601; without offset in the time zone of the settings'),
            'newsletter' => $schema->boolean()->description('a newsletter: only to subscribed people (needs the newsletter switched on)'),
        ];
    }
}
