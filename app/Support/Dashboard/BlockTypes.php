<?php

namespace App\Support\Dashboard;

use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Support\Auth\Permissions;
use App\Support\Input\TrimInput;
use App\Support\People\CoreFields;
use App\Support\RequestMemo;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The kinds of blocks of the dashboard: how large they begin, what can be set and who sees them.
 *
 * Whether somebody sees a block is always asked for the person who looks, never for the one who placed it (hidden()).
 */
final class BlockTypes
{
    /**
     * icon, w and h: what a new block begins with. once: at most one per area, as every one would show the same. later: its figures cost the
     * database much; they are loaded right after the page. empty: nothing to see before something is entered in its dialog.
     *
     * @var array<string, array{icon: string, w: int, h: int, once?: bool, later?: bool, empty?: bool}>
     */
    public const array ALL = [
        'text' => ['icon' => 'heroicon-o-megaphone', 'w' => 6, 'h' => 3, 'empty' => true],
        'notes' => ['icon' => 'heroicon-o-pencil-square', 'w' => 4, 'h' => 6],
        'todo' => ['icon' => 'heroicon-o-check-circle', 'w' => 4, 'h' => 6],
        'links' => ['icon' => 'heroicon-o-link', 'w' => 4, 'h' => 5, 'empty' => true],
        'birthdays' => ['icon' => 'heroicon-o-cake', 'w' => 4, 'h' => 8, 'later' => true],
        'calendar' => ['icon' => 'heroicon-o-calendar-days', 'w' => 4, 'h' => 6],
        'counter' => ['icon' => 'heroicon-o-users', 'w' => 3, 'h' => 4, 'later' => true],
        'tasks' => ['icon' => 'heroicon-o-clipboard-document-check', 'w' => 4, 'h' => 5, 'once' => true],
        'events' => ['icon' => 'heroicon-o-ticket', 'w' => 8, 'h' => 16, 'once' => true],
        'registrations' => ['icon' => 'heroicon-o-user-plus', 'w' => 4, 'h' => 10, 'later' => true],
        'finance' => ['icon' => 'heroicon-o-banknotes', 'w' => 4, 'h' => 6, 'once' => true, 'later' => true],
        'forms' => ['icon' => 'heroicon-o-document-text', 'w' => 8, 'h' => 4, 'once' => true, 'later' => true],
        'automations' => ['icon' => 'heroicon-o-bolt', 'w' => 4, 'h' => 8, 'once' => true, 'later' => true],
        'system' => ['icon' => 'heroicon-o-bell-alert', 'w' => 12, 'h' => 4, 'once' => true],
        'news' => ['icon' => 'heroicon-o-sparkles', 'w' => 4, 'h' => 6, 'once' => true],
    ];

    public const int MAX_TITLE = 100;

    public const int MAX_TEXT = 20000;

    public const int MAX_NOTE = 5000;

    public const int MAX_TODOS = 50;

    public const int MAX_LINKS = 20;

    /** An address a browser opens as a page or a mail: no "javascript:", and "//other.example" is no page of Kasmin. */
    public const string URL = '~^(?:https?://[^\s/]|/(?![/\\\\])|mailto:[^\s@]+@)[^\s\\\\]*$~i';

    /** Who a block "counter" counts. */
    public const array COUNTS = ['members', 'people', 'group'];

    /**
     * Why the logged-in person does not see blocks of this type, or null: "right" (its roles do not allow it) or "off" (the function
     * is not used).
     *
     * @return 'right'|'off'|null
     */
    public static function hidden(string $type): ?string
    {
        $events = fn (): bool => Permissions::current('events') || Permissions::restriction() !== [];
        $allowed = match ($type) {
            'birthdays', 'counter' => Permissions::current('people') || Permissions::restriction('people') !== [],
            'calendar', 'registrations' => $events(),
            'events' => Permissions::current('finance') || $events(),
            'forms' => self::eventsOfForms() !== [],
            // About the whole organisation: not for who has a role only for its own events.
            'tasks' => array_any(Permissions::AREAS, fn (string $area): bool => Permissions::current($area)),
            'finance' => Permissions::current('finance'),
            'automations' => Permissions::current('automations'),
            'system' => Permissions::administrator(),
            default => true,
        };
        if (! $allowed) {
            return 'right';
        }
        $used = match ($type) {
            'birthdays' => CoreFields::field('birth_date')->active,
            'forms' => RequestMemo::remember('dashboard.forms_asked', fn (): bool => Form::withSetting('track_missing')->exists()),
            default => true,
        };

        return $used ? null : 'off';
    }

    /** @return array{icon: string, w: int, h: int, once?: bool, later?: bool, empty?: bool} */
    public static function of(string $type): array
    {
        return self::ALL[$type] ?? throw new \InvalidArgumentException("No block {$type}.");
    }

    public static function once(string $type): bool
    {
        return self::of($type)['once'] ?? false;
    }

    /**
     * The block for the personal area of who may not choose among the groups (any more, with a role for its own events only): without its
     * group, so about all the people it sees.
     */
    public static function withoutForeignGroup(Block $block): Block
    {
        if (! isset($block->settings['group']) || Permissions::current('people')) {
            return $block;
        }
        $settings = array_diff_key($block->settings, ['group' => true]);

        return $block->withSettings($block->type === 'counter' ? ['count' => 'people'] + $settings : $settings);
    }

    /**
     * The heading of a block: the title given to it, the group it is about, or the name of its type. The group is named only to who may see
     * the groups.
     */
    public static function heading(Block $block): string
    {
        if ($block->title() !== null) {
            return $block->title();
        }
        $name = (string) __('dashboard.blocks.'.$block->type.'.name');
        $group = $block->settings['group'] ?? null;
        if ($block->type === 'counter') {
            $count = $block->count();
            if ($count !== 'group') {
                return (string) __('dashboard.counts.'.$count);
            }
        }
        $group = is_int($group) && Permissions::current('people') ? Group::query()->whereKey($group)->value('name') : null;

        return ! is_string($group) ? $name : ($block->type === 'counter' ? $group : $name.' – '.$group);
    }

    /**
     * What is stored for a block of the type: checked, trimmed, the text of the editor made safe; everything unknown is left out.
     *
     * @param  array<array-key, mixed>  $input
     * @param  string  $at  in front of the names of the fields in the messages ("settings.", "blocks.2.settings.")
     * @return array<string, mixed>
     */
    public static function settings(string $type, array $input, string $at = ''): array
    {
        $input = Arr::only($input, array_keys(array_filter(self::rules($type), fn (string $key): bool => ! str_contains($key, '.'), ARRAY_FILTER_USE_KEY)));
        array_walk_recursive($input, function (mixed &$value): void {
            $value = is_string($value) ? TrimInput::text($value) : $value;
            $value = $value === '' ? null : $value;
        });
        $rules = $names = [];
        foreach (self::rules($type, $at) as $key => $rule) {
            $rules[$at.$key] = $rule;
            $names[$at.$key] = (string) __('dashboard.fields.'.preg_replace('/^items\.\*\./', '', $key));
        }
        /** @var array<string, mixed> $data */
        $data = $at === '' ? $input : Arr::undot([rtrim($at, '.') => $input]);
        /** @var array<string, mixed> $valid */
        $valid = Validator::make($data, $rules, [], $names)->validate();
        $valid = $at === '' ? $valid : (array) data_get($valid, rtrim($at, '.'), []);

        return self::stored($type, $valid, $at);
    }

    /**
     * @param  string  $at  as in settings(): a rule that names another field names it in full
     * @return array<string, list<mixed>>
     */
    private static function rules(string $type, string $at = ''): array
    {
        // The groups of the organisation are for who may see everybody: a role for its own events chooses among all of its people.
        $group = Permissions::current('people') ? ['nullable', 'integer', 'exists:groups,id'] : ['prohibited'];

        return ['title' => ['nullable', 'string', 'max:'.self::MAX_TITLE]] + match ($type) {
            'text' => ['html' => ['nullable', 'string', 'max:'.self::MAX_TEXT]],
            'notes' => ['text' => ['nullable', 'string', 'max:'.self::MAX_NOTE]],
            'todo' => ['items' => ['nullable', 'array', 'max:'.self::MAX_TODOS], 'items.*.id' => ['nullable', 'string', 'regex:'.Block::ID, 'distinct'],
                'items.*.text' => ['required', 'string', 'max:200'], 'items.*.done' => ['nullable', 'boolean']],
            'links' => ['items' => ['nullable', 'array', 'max:'.self::MAX_LINKS], 'items.*.label' => ['required', 'string', 'max:100'],
                'items.*.url' => ['required', 'string', 'max:500', 'regex:'.self::URL]],
            'birthdays' => ['group' => $group, 'days' => ['nullable', 'integer', 'between:1,366'], 'limit' => ['nullable', 'integer', 'between:1,50']],
            'calendar' => ['days' => ['nullable', 'integer', 'between:1,366'], 'limit' => ['nullable', 'integer', 'between:1,50']],
            'registrations' => ['days' => ['nullable', 'integer', 'between:1,90'], 'limit' => ['nullable', 'integer', 'between:1,50']],
            'counter' => ['count' => ['nullable', 'in:'.implode(',', self::COUNTS)], 'group' => ['required_if:'.$at.'count,group', ...$group], 'subgroups' => ['nullable', 'boolean']],
            'news' => ['limit' => ['nullable', 'integer', 'between:1,10']],
            default => [],
        };
    }

    /**
     * @param  array<array-key, mixed>  $valid
     * @return array<string, mixed>
     */
    private static function stored(string $type, array $valid, string $at): array
    {
        $settings = [];
        foreach ($valid as $key => $value) {
            if ($value === null) {
                continue; // the value every block of the type begins with
            }
            $settings[(string) $key] = match ($key) {
                'html' => BlockText::clean(is_string($value) ? $value : '', $at.'html'),
                'group', 'days', 'limit' => is_numeric($value) ? (int) $value : 0,
                'subgroups' => filter_var($value, FILTER_VALIDATE_BOOL),
                'items' => array_values(array_map(fn (mixed $item): array => self::item($type, is_array($item) ? $item : []), is_array($value) ? $value : [])),
                default => $value,
            };
        }
        if ($type === 'counter' && ($settings['count'] ?? 'members') !== 'group') {
            unset($settings['group']); // of an earlier choice
        }

        return array_filter($settings, fn (mixed $value): bool => $value !== '');
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @return array<string, mixed>
     */
    private static function item(string $type, array $item): array
    {
        return $type === 'links' ? ['label' => $item['label'] ?? '', 'url' => $item['url'] ?? '']
            : ['id' => $item['id'] ?? Str::lower(Str::random(8)), 'text' => $item['text'] ?? '', 'done' => filter_var($item['done'] ?? false, FILTER_VALIDATE_BOOL)];
    }

    /** Whether a block has nothing to say right now and is left out: forms are asked for, but no event is near. */
    public static function quiet(string $type): bool
    {
        if ($type !== 'forms') {
            return false;
        }
        $own = self::eventsOfForms();

        return ! Event::query()->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDays(120))->whereNotIn('status', ['cancelled', 'draft'])
            ->when($own !== null, fn ($q) => $q->whereIn('id', $own))->exists();
    }

    /**
     * The events whose confirmed and missing forms the person sees counted; null: all. Only numbers, so whoever works with people, forms or
     * invoices sees them as well; a role for the own events only those of these.
     *
     * @return list<int>|null
     */
    public static function eventsOfForms(): ?array
    {
        $own = array_any(['forms', 'people', 'finance'], fn (string $area): bool => Permissions::current($area)) ? null : Permissions::restriction();

        return $own === null ? null : array_map(intval(...), $own);
    }
}
