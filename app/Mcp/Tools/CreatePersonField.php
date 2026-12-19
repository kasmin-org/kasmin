<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_person_field')]
#[Description('Creates a custom field of people. Values are not encrypted: confidential data such as health belong into forms (safety sheet), never into a custom field. Show the human the field before creating it.')]
class CreatePersonField extends ApiTool
{
    public const ENDPOINT = ['POST', '/person-fields'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('name, unique among the custom fields')->required(),
            'type' => $schema->string()->enum(['text', 'number', 'date', 'choice', 'auto_number'])->description('text, number, date, choice or auto_number (member number); cannot change while people have a value')->required(),
            'multiple' => $schema->boolean()->description('choice: several at once; back to one only while nobody has more than one'),
            'choices' => $schema->array()->description('choice: the whole list in its order, each a label or an object {id, label, with_text (asks for a text, e.g. "Yes, namely:"), means_none (answered, but nothing to report, e.g. "None")}. Give the id to rename a choice: no value changes. What is left out is deleted, or only no longer offered while people have it'),
            'help' => $schema->string()->description('help text shown below the field'),
            'required' => $schema->boolean()->description('cannot be left empty on the person page and via the API'),
            'unique' => $schema->boolean()->description('text and number: no two people have the same value'),
            'active' => $schema->boolean()->description('switched off, the field is hidden everywhere and its values are kept'),
            'sort' => $schema->integer()->description('order (lower first)'),
            'view_area' => $schema->string()->description('area of the permissions that sees the field: people (default), health, finance, events …'),
            'edit_area' => $schema->string()->description('area of the permissions that edits the field'),
            'reminder_days' => $schema->integer()->description('date fields: a notification this many days before the date expires'),
            'number_format' => $schema->string()->description('auto_number: e.g. M-{number:4} or {year}-{number}'),
            'next_number' => $schema->integer()->description('auto_number: the number the next person gets'),
            'auto_assign' => $schema->string()->enum(['new', 'year_membership', 'any_membership', 'manual'])->description('auto_number: to every new person, with the first open-ended membership (default), with the first membership of any kind (also one for the duration of an event), or only by hand; date: filled in with the first day of the first such membership while it is empty (year_membership, any_membership – e.g. the day of joining), default manual'),
            'portal' => $schema->string()->enum(['hidden', 'visible', 'editable'])->description('in the portal: hidden (default), visible to the person and its legal guardians, or editable by them (never for auto_number)'),
            'applies_to' => $schema->string()->enum(['all', 'groups'])->description('for whom the field is: all people (default) or only the members of the groups in "groups" (hidden and not required for everybody else)'),
            'groups' => $schema->array()->items($schema->string())->description('with applies_to groups: ids or exact names of the groups, at least one (see list_groups)'),
            'section' => $schema->string()->description('the section (heading) the field is shown under: id or exact name, see list_person_field_sections'),
        ];
    }
}
