<?php

namespace App\Support\People;

use App\Models\Form;
use App\Models\Group;
use App\Support\Audit\Audit;
use App\Support\Forms\Audience;
use App\Support\System\Docs;
use Illuminate\Support\Facades\DB;

/**
 * Deleting a group that person forms are "only for" (0.50): the group drops out of their setting. A form whose last
 * group it was applies to everybody from then on. The admin interface (the delete dialog) and REST/MCP (409 with the
 * same list until the deletion is confirmed) name the forms before.
 *
 *   form "Hoodie sizes" only for: Team, Kitchen      delete "Team"  ──►  only for: Kitchen
 *   form "Camp sheet"   only for: Team               delete "Team"  ──►  for everybody
 */
final class GroupDeletion
{
    /**
     * The forms that are only for this group (among others); "last": the group is their only one, so they apply to
     * everybody after the deletion.
     *
     * @return array{forms: list<array{id: int, name: string, last: bool}>}
     */
    public static function affected(Group $group): array
    {
        $forms = Form::query()->where('applies_to', 'groups')->whereIn('id', DB::table('form_groups')->select('form_id')->where('group_id', $group->id))
            ->orderBy('name')->get()->map(fn (Form $f) => ['id' => (int) $f->id, 'name' => $f->label(), 'last' => Audience::groupIds($f) === [(int) $group->id]])->values()->all();

        return ['forms' => array_values($forms)];
    }

    /**
     * Deletes the group (every way: the admin interface, also in bulk, REST and MCP); the model takes it out of the
     * forms first (dropFromSettings). Returns what was affected.
     *
     * @return array{forms: list<array{id: int, name: string, last: bool}>}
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
     * Before a group is deleted (Group::deleting): it drops out of the forms; a form left without groups is for everybody. Each
     * change is logged, and once more with the group.
     */
    public static function dropFromSettings(Group $group): void
    {
        $affected = self::affected($group);
        if ($affected['forms'] === []) {
            return;
        }
        DB::transaction(function () use ($group, $affected): void {
            foreach ($affected['forms'] as $row) {
                $form = Form::query()->findOrFail($row['id']);
                $rest = array_values(array_diff(Audience::groupIds($form), [(int) $group->id]));
                if ($rest === []) {
                    $form->forceFill(['applies_to' => 'all'])->save();
                }
                Audience::setGroups($form, $rest === [] ? 'all' : 'groups', $rest);
            }
            Audit::record('group.deleted_from_settings', $group, null, [
                'forms' => array_column($affected['forms'], 'name'),
                'for_everybody' => array_column(array_filter($affected['forms'], fn (array $r) => $r['last']), 'name'),
            ]);
        });
    }

    /** The text of the delete dialog (Markdown): which forms, what happens, the link to the documentation. */
    public static function message(Group $group): string
    {
        $affected = self::affected($group);
        $below = $group->children()->count();
        $subgroups = $below > 0 ? ' '.trans_choice('admin.group.delete_subgroups', $below, ['count' => $below]) : '';
        if ($affected['forms'] === []) {
            return __('admin.group.delete_plain').$subgroups;
        }
        $line = fn (array $row) => '- '.__('admin.group.delete_form', ['name' => $row['name']]).($row['last'] ? ' – **'.__('admin.group.delete_for_everybody').'**' : '');
        $lines = [
            (string) __('admin.group.delete_used', ['group' => $group->name]),
            '',
            ...array_map($line, $affected['forms']),
            '',
            __('admin.group.delete_used_hint', ['url' => self::docsUrl()]).$subgroups,
        ];

        return implode("\n", $lines);
    }

    public static function docsUrl(): string
    {
        return Docs::url('people/groups').(app()->getLocale() === 'de' ? '#gruppe-löschen' : '#deleting-a-group');
    }
}
