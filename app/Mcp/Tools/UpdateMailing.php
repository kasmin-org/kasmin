<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_mailing')]
#[Description('Changes the draft of a mailing; what is left out stays as it is. A prepared mailing becomes a draft again when its recipients, its template or its files change: prepare it once more (prepare_mailing) before asking for the release. Nothing is sent.')]
class UpdateMailing extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/mailings/{mailing}'];

    private const array CLEARABLE = ['event', 'groups', 'people', 'statuses', 'documents', 'scheduled_at'];

    protected string $scope = 'mail:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, self::CLEARABLE), ['mailing' => 'id']);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('mailing id from list_mailings')->required(),
            'name' => $schema->string()->description('name'),
            'template' => $schema->string()->description('id or exact name of the mail template, see list_mail_templates'),
            'event' => $schema->string()->description('event id'),
            'groups' => $schema->array()->items($schema->integer())->description('group ids, replacing the ones chosen before'),
            'people' => $schema->array()->items($schema->string())->description('person ids, replacing the ones chosen before'),
            'statuses' => $schema->array()->items($schema->string())->description('participation statuses'),
            'documents' => $schema->array()->items($schema->integer())->description('documents of events to attach (ids from list_event_documents), replacing the ones chosen before'),
            'routing' => $schema->string()->description('guardians, person or both'),
            'combine' => $schema->string()->description('or: groups and event added up; and: only participants of the event who are also in one of the groups'),
            'by_email' => $schema->boolean()->description('way e-mail'),
            'by_post' => $schema->boolean()->description('way post: letters on To print'),
            'one_per_family' => $schema->boolean()->description('siblings in one mail'),
            'scheduled_at' => $schema->string()->description('send from, ISO 8601; without offset in the time zone of the settings'),
            'newsletter' => $schema->boolean()->description('a newsletter: only to subscribed people'),
            'clear' => $schema->array()->items($schema->string()->enum(self::CLEARABLE))->description('fields to empty, e.g. event'),
        ];
    }
}
