<?php

namespace App\Support\People;

use App\Models\Form;
use App\Models\Group;
use App\Models\PersonField;
use App\Support\Audit\Audit;
use App\Support\Forms\Audience;
use App\Support\System\Docs;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Deleting a group that custom fields or person forms are "only for" (G2, 0.50): the group drops out of their setting. A
 * field or form whose last group it was applies to everybody from then on. The admin interface (the delete dialog) and
 * REST/MCP (409 with the same list until the deletion is confirmed) name the fields and forms before.
 *
 *   field "Hoodie size" only for: Team, Kitchen      delete "Team"  ──►  only for: Kitchen
 *   form  "Camp sheet"  only for: Team                delete "Team"  ──►  for everybody
 */
final class GroupDeletion
{
    /**
     * The fields and forms that are only for this group (among others); "last": the group is their only one, so they apply
     * to everybody after the deletion.
     *
     * @return array{fields: list<array{id: int, name: string, last: bool}>, forms: list<array{id: int, name: string, last: bool}>}
     */
    public static function affected(Group $group): array
    {
        try {
            $fields = PersonField::query()->where('applies_to', 'groups')->whereIn('id', DB::table('person_field_groups')->select('person_field_id')->where('group_id', $group->id))
                ->orderBy('name')->get()->map(fn (PersonField $f) => ['id' => (int) $f->id, 'name' => (string) $f->name, 'last' => PersonFields::groupIds($f) === [(int) $group->id]])->values()->all();
            $forms = Form::query()->where('applies_to', 'groups')->whereIn('id', DB::table('form_groups')->select('form_id')->where('group_id', $group->id))
                ->orderBy('name')->get()->map(fn (Form $f) => ['id' => (int) $f->id, 'name' => $f->label(), 'last' => Audience::groupIds($f) === [(int) $group->id]])->values()->all();
        } catch (QueryException) {
            return ['fields' => [], 'forms' => []]; // before the migrations of 0.43 ran
        }

        return ['fields' => array_values($fields), 'forms' => array_values($forms)];
    }

    /**
     * Deletes the group (every way: the admin interface, also in bulk, REST and MCP); the model takes it out of the fields and
     * forms first (dropFromSettings). Returns what was affected.
     *
     * @return array{fields: list<array{id: int, name: string, last: bool}>, forms: list<array{id: int, name: string, last: bool}>}
     */
    public static function delete(Group $group): array
    {
        return DB::transaction(function () use ($group) {
            $affected = self::affected($group);
            $group->delete();

            return $affected;
        });
    }

    /**
     * Before a group is deleted (Group::deleting): it drops out of the fields and forms; a field or form left without groups
     * is for everybody. Each change is logged, and once more with the group.
     */
    public static function dropFromSettings(Group $group): void
    {
        $affected = self::affected($group);
        if ($affected['fields'] === [] && $affected['forms'] === []) {
            return;
        }
        DB::transaction(function () use ($group, $affected): void {
            foreach ($affected['fields'] as $row) {
                $field = PersonField::query()->findOrFail($row['id']);
                $rest = array_values(array_diff(PersonFields::groupIds($field), [(int) $group->id]));
                PersonFields::setAppliesTo($field, $rest === [] ? 'all' : 'groups', $rest);
            }
            foreach ($affected['forms'] as $row) {
                $form = Form::query()->findOrFail($row['id']);
                $rest = array_values(array_diff(Audience::groupIds($form), [(int) $group->id]));
                if ($rest === []) {
                    $form->forceFill(['applies_to' => 'all'])->save();
                }
                Audience::setGroups($form, $rest === [] ? 'all' : 'groups', $rest);
            }
            // A field for everybody now: the values of people outside the group count from now on, also for groups with rules
            // on the field (G3); the members of the group are marked by the deletion itself.
            $everybody = array_column(array_filter($affected['fields'], fn (array $r) => $r['last']), 'id');
            if ($everybody !== []) {
                app(RuleGroupRefresh::class)->mark(DB::table('person_field_values')->whereIn('person_field_id', $everybody)->distinct()->pluck('person_id')->all());
            }
            Audit::record('group.deleted_from_settings', $group, null, [
                'fields' => array_column($affected['fields'], 'name'), 'forms' => array_column($affected['forms'], 'name'),
                'for_everybody' => array_column(array_filter([...$affected['fields'], ...$affected['forms']], fn (array $r) => $r['last']), 'name'),
            ]);
        });
    }

    /** The text of the delete dialog (Markdown): which fields and forms, what happens, the link to the documentation. */
    public static function message(Group $group): string
    {
        $affected = self::affected($group);
        if ($affected['fields'] === [] && $affected['forms'] === []) {
            return (string) __('admin.group.delete_plain');
        }
        $line = fn (array $row, string $kind) => '- '.__('admin.group.delete_'.$kind, ['name' => $row['name']]).($row['last'] ? ' – **'.__('admin.group.delete_for_everybody').'**' : '');
        $lines = [
            (string) __('admin.group.delete_used', ['group' => $group->name]),
            '',
            ...array_map(fn (array $r) => $line($r, 'field'), $affected['fields']),
            ...array_map(fn (array $r) => $line($r, 'form'), $affected['forms']),
            '',
            (string) __('admin.group.delete_used_hint', ['url' => self::docsUrl()]),
        ];

        return implode("\n", $lines);
    }

    public static function docsUrl(): string
    {
        return Docs::url('admin/groups').(app()->getLocale() === 'de' ? '#gruppe-löschen' : '#deleting-a-group');
    }
}
