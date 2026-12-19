<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('save_form_definition')]
#[Description('Creates a form or replaces its definition (new version, answers stay). Fields are matched by their key; a field without a key is new, and fields that are missing in the definition are removed. Keep the keys of get_form_definition. A person form only for members of some groups has applies_to "groups" and "groups": names or ids of existing groups. Person forms: min_age/max_age (both included), health_data (lists of the safety role; switching it off needs health:write once there are answers), send_reminders, track_missing (list "Still missing", dashboard, portal tasks) and mail_templates {request, confirm, reminder, thanks}: internal keys of mail templates, null = the general ones.')]
class SaveFormDefinition extends ApiTool
{
    public const ENDPOINT = ['PUT', '/forms/{form}/definition'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/forms/'.rawurlencode((string) ($args['form'] ?? '')).'/definition';

        return $this->call('PUT', $path, (array) ($args['definition'] ?? []));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'form' => $schema->string()->description('id or exact name of the form; a new form is created when no form has this name')->required(),
            'definition' => $schema->object()->description('definition as returned by get_form_definition. choices of a field: the whole list, each a label or {id, label, with_text, means_none}; give the id to rename a choice, so that the answers stay; what is left out is deleted, or only no longer offered once there are answers')->required(),
        ];
    }
}
