<?php

namespace App\Support\Dashboard;

use App\Models\DashboardLayout;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Input\TrimInput;
use App\Support\RequestMemo;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The two areas of the dashboard and every change of them, for the admin interface, REST and MCP alike:
 *
 *   general    everybody in the admin interface sees it, only administrators change it; empty until one puts something there
 *   personal   only the person itself sees and changes it, nobody else, administrators included; begins with a useful selection
 *
 * An area is stored once it was changed; until then it has its standard blocks, so a new installation needs no set-up. Everything here acts
 * for the logged-in person (or the owner of the API token): there is no way to name another person.
 *
 * @phpstan-type Undo array{area: string, removed: list<array<string, mixed>>, added: array<string, mixed>, settings: array<string, mixed>, items: array<string, mixed>, places: array<string, mixed>}
 */
final class Dashboards
{
    public const string GENERAL = 'general';

    public const string PERSONAL = 'personal';

    public const array AREAS = [self::GENERAL, self::PERSONAL];

    /** Blocks of one area: enough for every page, and the page stays fast. */
    public const int MAX_BLOCKS = 20;

    /** What a personal area begins with: the type of the block and its place. Who may not see one begins without it. */
    private const array STANDARD = [
        'tasks' => [0, 0, 4], 'finance' => [0, 10, 4], 'automations' => [0, 20, 4],
        'events' => [4, 0, 8], 'forms' => [4, 20, 8],
    ];

    /** Whether the logged-in person may see the dashboard at all: who has a role for the admin interface. */
    public static function person(): Person
    {
        $person = Auth::user();
        if (! $person instanceof Person || ! Permissions::administrative($person)) {
            throw new AuthorizationException;
        }

        return $person;
    }

    public static function mayChange(string $area): bool
    {
        return $area === self::PERSONAL || ($area === self::GENERAL && Permissions::administrator());
    }

    /**
     * The blocks of an area in reading order, whether the person sees them or not.
     *
     * @return list<Block>
     */
    public function blocks(string $area): array
    {
        $rows = $this->rows();
        $stored = $rows[$area === self::GENERAL ? 0 : 1] ?? null;

        $blocks = $stored !== null ? self::read($stored) : $this->standard($area);

        return $area === self::PERSONAL ? array_map(BlockTypes::withoutForeignGroup(...), $blocks) : $blocks;
    }

    /**
     * The blocks the person sees, without gaps where one is left out.
     *
     * @return list<Block>
     */
    public function visible(string $area): array
    {
        return Grid::settle(array_values(array_filter($this->blocks($area), fn (Block $block): bool => $this->hidden($area, $block) === null && ! BlockTypes::quiet($block->type))));
    }

    /**
     * Why the person does not see a block: its roles ("right"), a function that is not used ("off"), or because the general area
     * shows the same already ("twice").
     *
     * @return 'right'|'off'|'twice'|null
     */
    public function hidden(string $area, Block $block): ?string
    {
        $hidden = BlockTypes::hidden($block->type);
        if ($hidden !== null || $area === self::GENERAL || ! BlockTypes::once($block->type)) {
            return $hidden;
        }

        return array_any($this->blocks(self::GENERAL), fn (Block $other): bool => $other->type === $block->type) ? 'twice' : null;
    }

    /** @phpstan-impure it reads what is stored at this moment */
    public function find(string $area, string $id): ?Block
    {
        return array_find($this->blocks($area), fn (Block $block): bool => $block->id === $id);
    }

    /** Whether the area was changed and can go back to its standard. */
    public function changed(string $area): bool
    {
        return isset($this->rows()[$area === self::GENERAL ? 0 : 1]);
    }

    /** Whether the person sees a block of this type somewhere on its dashboard. */
    public function shows(string $type): bool
    {
        return array_any(self::AREAS, fn (string $area): bool => array_any($this->blocks($area), fn (Block $block): bool => $block->type === $type && $this->hidden($area, $block) === null));
    }

    /**
     * Adds a block where there is room below the others.
     *
     * @return array{id: string, undo: Undo}
     */
    public function add(string $area, string $type): array
    {
        $id = Str::lower(Str::random(8));
        $undo = $this->change($area, function (array $blocks) use ($area, $type, $id): array {
            if (! isset(BlockTypes::ALL[$type]) || BlockTypes::hidden($type) === 'right') {
                throw new AuthorizationException;
            }
            $size = BlockTypes::of($type);
            ['x' => $x, 'y' => $y] = Grid::free($blocks, $size['w']);
            $blocks[] = new Block($id, $type, $x, $y, $size['w'], $size['h'], true);
            self::guard($area, $blocks);

            return $blocks;
        });

        return ['id' => $id, 'undo' => $undo];
    }

    /**
     * Moves and resizes blocks: the places of all or some of them, as the browser shows them.
     *
     * @param  array<array-key, mixed>  $places  rows of id, x, y, w, h and fit
     * @return Undo
     */
    public function arrange(string $area, array $places): array
    {
        $byId = [];
        foreach (array_slice($places, 0, self::MAX_BLOCKS) as $place) {
            if (is_array($place) && is_string($place['id'] ?? null)) {
                $byId[$place['id']] = $place;
            }
        }

        return $this->change($area, fn (array $blocks): array => array_map(fn (Block $block): Block => $block->at($byId[$block->id] ?? []), $blocks), audit: false);
    }

    /**
     * What was set in the dialog of a block; the to-dos and the note, which it does not show, stay as they are stored at this moment.
     *
     * @param  array<array-key, mixed>  $input
     * @param  string|null  $seen  version() of the settings the dialog began with; null: whatever is stored
     * @return Undo
     *
     * @throws ChangedMeanwhile when something else is stored by now
     */
    public function configure(string $area, string $id, array $input, ?string $seen = null): array
    {
        return $this->update($area, $id, function (Block $block) use ($area, $input, $seen): array {
            $block = $area === self::PERSONAL ? BlockTypes::withoutForeignGroup($block) : $block;
            if ($seen !== null && $seen !== self::version(self::ofDialog($block))) {
                throw new ChangedMeanwhile($block);
            }

            return BlockTypes::settings($block->type, $input + array_diff_key($block->settings, self::ofDialog($block)));
        }, audit: true);
    }

    /**
     * Stores a note – unless somebody (or another window) has written into it since $seen.
     *
     * @param  string  $seen  version() of the text the writing began with
     * @return Undo
     *
     * @throws ChangedMeanwhile
     */
    public function write(string $area, string $id, string $text, string $seen): array
    {
        return $this->update($area, $id, function (Block $block) use ($text, $seen): array {
            // The same text twice (an answer that got lost) is no conflict.
            if ($seen !== self::version($block->text('text')) && TrimInput::text($text) !== $block->text('text')) {
                throw new ChangedMeanwhile($block);
            }

            return BlockTypes::settings($block->type, ['text' => $text] + $block->settings);
        });
    }

    /** A short mark of a content: another content has another one. */
    public static function version(mixed $content): string
    {
        return md5((string) json_encode(self::inOrder($content)));
    }

    /**
     * What the dialog of a block changes: not the to-dos and the note, which are changed in the block itself.
     *
     * @return array<string, mixed>
     */
    public static function ofDialog(Block $block): array
    {
        return match ($block->type) {
            'todo' => array_diff_key($block->settings, ['items' => true]),
            'notes' => array_diff_key($block->settings, ['text' => true]),
            default => $block->settings,
        };
    }

    /**
     * Changes the settings of one block, read again at this moment: two ticks right after each other both count.
     *
     * @param  Closure(Block): array<string, mixed>  $settings
     * @param  bool  $audit  not for what is written in the block itself: every tick and every pause while typing would be an entry
     * @return Undo
     */
    public function update(string $area, string $id, Closure $settings, bool $audit = false): array
    {
        return $this->change($area, fn (array $blocks): array => array_map(fn (Block $block): Block => $block->id === $id ? $block->withSettings($settings($block)) : $block, $blocks), $audit);
    }

    /** @return Undo */
    public function remove(string $area, string $id): array
    {
        return $this->change($area, fn (array $blocks): array => array_values(array_filter($blocks, fn (Block $block): bool => $block->id !== $id)));
    }

    /**
     * The standard blocks again.
     *
     * @return Undo
     */
    public function reset(string $area): array
    {
        return $this->change($area, fn (): array => $this->standard($area));
    }

    /**
     * The whole area at once (REST and MCP): blocks with an id of the area keep what is not given, the others are new.
     *
     * @param  list<array<array-key, mixed>>  $rows  checked by the caller: type, and x, y, w, h, fit, settings as they are given
     * @return Undo
     */
    public function replace(string $area, array $rows): array
    {
        return $this->change($area, function (array $blocks) use ($area, $rows): array {
            $known = [];
            foreach ($blocks as $block) {
                $known[$block->id] = $block;
            }
            $new = [];
            foreach ($rows as $i => $row) {
                $type = is_string($row['type'] ?? null) ? $row['type'] : '';
                $size = BlockTypes::of($type);
                $old = is_string($row['id'] ?? null) ? ($known[$row['id']] ?? null) : null;
                $old = $old?->type === $type ? $old : null;
                unset($known[$old->id ?? '']); // an id counts once
                $free = Grid::free($new, min(Grid::COLUMNS, max(Grid::MIN_WIDTH, is_int($row['w'] ?? null) ? $row['w'] : $size['w'])));
                $block = $old ?? new Block(Str::lower(Str::random(8)), $type, $free['x'], $free['y'], $size['w'], $size['h'], true);
                if (is_array($row['settings'] ?? null)) {
                    $block = $block->withSettings(BlockTypes::settings($type, $row['settings'], 'blocks.'.$i.'.settings.'));
                }
                // Who gives a height wants it; without one the block is as high as its content.
                $new[] = $block->at($row + (isset($row['h']) && ! isset($row['fit']) ? ['fit' => false] : []));
            }
            self::guard($area, $new);

            return $new;
        });
    }

    /**
     * Takes back what one change did and nothing else: what somebody changed since then – a setting, a place, a to-do, a block that is gone –
     * stays as it is now. Returns whether anything was taken back.
     *
     * @param  array<string, mixed>  $undo  from one of the changes above
     */
    public function restore(array $undo): bool
    {
        $part = fn (string $key): array => is_array($undo[$key] ?? null) ? $undo[$key] : [];
        [$added, $settings, $items, $places] = [$part('added'), $part('settings'), $part('items'), $part('places')];
        $done = false;
        $this->change(is_string($undo['area'] ?? null) ? $undo['area'] : '', function (array $blocks) use ($part, $added, $settings, $items, $places, &$done): array {
            $before = $blocks;
            // Added by the change, and nobody has set or written anything in it since.
            $blocks = array_values(array_filter($blocks, fn (Block $block): bool => ! array_key_exists($block->id, $added) || ! self::same($block->settings, $added[$block->id])));
            foreach ($part('removed') as $row) {
                $block = is_array($row) ? Block::fromArray($row) : null;
                $types = array_map(fn (Block $other): string => $other->type, $blocks);
                if ($block !== null && count($blocks) < self::MAX_BLOCKS && ! array_any($blocks, fn (Block $other): bool => $other->id === $block->id)
                    && (! BlockTypes::once($block->type) || ! in_array($block->type, $types, true))) {
                    $blocks[] = $block;
                }
            }
            $blocks = array_map(function (Block $block) use ($settings, $items, $places): Block {
                $block = self::settingsBack($block, is_array($settings[$block->id] ?? null) ? $settings[$block->id] : []);
                $block = self::itemsBack($block, is_array($items[$block->id] ?? null) ? $items[$block->id] : []);
                $place = is_array($places[$block->id] ?? null) ? $places[$block->id] : [];

                return is_array($place['before'] ?? null) && self::same($place['after'] ?? null, $block->place()) ? $block->at($place['before']) : $block;
            }, $blocks);
            $blocks = Grid::settle($blocks);
            $done = ! self::same(self::rowsOf($blocks), self::rowsOf($before));

            return $blocks;
        }, audit: $part('removed') !== [] || $added !== [] || $settings !== []);

        return $done;
    }

    /** @param  array<array-key, mixed>  $changes  key => before and after; before null: it was not set */
    private static function settingsBack(Block $block, array $changes): Block
    {
        $settings = $block->settings;
        foreach ($changes as $key => $change) {
            if (is_string($key) && is_array($change) && self::same($settings[$key] ?? null, $change['after'] ?? null)) {
                $settings[$key] = $change['before'] ?? null;
            }
        }

        return $block->withSettings(array_filter($settings, fn (mixed $value): bool => $value !== null));
    }

    /**
     * Puts removed to-dos back to where they were, between those there are now.
     *
     * @param  array<array-key, mixed>  $removed  place in the list => to-do
     */
    private static function itemsBack(Block $block, array $removed): Block
    {
        if ($removed === [] || $block->type !== 'todo') {
            return $block;
        }
        $items = $block->items();
        $ids = array_column($items, 'id');
        foreach ($removed as $at => $item) {
            if (is_array($item) && ! in_array($item['id'] ?? null, $ids, true) && count($items) < BlockTypes::MAX_TODOS) {
                array_splice($items, (int) $at, 0, [$item]);
            }
        }

        return $block->withSettings(['items' => $items] + $block->settings);
    }

    /**
     * Reads the area, changes and stores it – one change at a time, so none is lost.
     *
     * @param  Closure(list<Block>): list<Block>  $change
     * @return Undo
     */
    private function change(string $area, Closure $change, bool $audit = true): array
    {
        $person = self::person();
        if (! self::mayChange($area)) {
            throw new AuthorizationException;
        }
        $owner = $area === self::GENERAL ? null : $person->id;

        /** @var Undo $undo */
        $undo = Cache::lock('kasmin.dashboard.'.($owner ?? $area), 10)->block(5, fn (): array => DB::transaction(function () use ($area, $owner, $change, $audit): array {
            $layout = DashboardLayout::query()->where('person_id', $owner)->oldest('id')->lockForUpdate()->first() ?? new DashboardLayout(['person_id' => $owner]);
            $before = $layout->exists ? self::read($layout->blocks ?? []) : $this->standard($area);
            $after = Grid::settle($change($before));
            $rows = self::rowsOf($after);
            if (self::same($rows, self::rowsOf($this->standard($area)))) {
                if ($layout->exists) {
                    $layout->delete(); // as it begins: nothing is stored, and a later version may begin with more
                }
            } else {
                $layout->fill(['blocks' => $rows])->save();
            }
            // Who sees a block of everybody should be able to ask who put it there; a personal area is nobody's business.
            if ($audit && $owner === null) {
                Audit::record('settings.dashboard_changed', null, null, ['blocks' => array_map(fn (Block $block): string => $block->type, $after)]);
            }

            return self::undo($area, $before, $after);
        }));

        return $undo;
    }

    /**
     * Only what the change did, with what it left behind, so that restore() sees what was changed since: the entry waits in the session (Undo).
     *
     * @param  list<Block>  $before
     * @param  list<Block>  $after
     * @return Undo
     */
    private static function undo(string $area, array $before, array $after): array
    {
        $now = [];
        foreach ($after as $block) {
            $now[$block->id] = $block;
        }
        $undo = ['area' => $area, 'removed' => [], 'added' => [], 'settings' => [], 'items' => [], 'places' => []];
        foreach ($before as $old) {
            $new = $now[$old->id] ?? null;
            unset($now[$old->id]);
            if ($new === null) {
                $undo['removed'][] = $old->toArray();

                continue;
            }
            if ($new->place() !== $old->place()) {
                $undo['places'][$old->id] = ['before' => $old->place(), 'after' => $new->place()];
            }
            foreach (array_keys($old->settings + $new->settings) as $key) {
                [$was, $is] = [$old->settings[$key] ?? null, $new->settings[$key] ?? null];
                if (self::same($was, $is)) {
                    continue;
                }
                if ($old->type === 'todo' && $key === 'items') {
                    $left = array_column($new->items(), 'id');
                    $undo['items'][$old->id] = array_filter($old->items(), fn (array $item): bool => ! in_array($item['id'] ?? null, $left, true));
                } else {
                    $undo['settings'][$old->id][$key] = ['before' => $was, 'after' => $is];
                }
            }
        }
        foreach ($now as $id => $block) {
            $undo['added'][$id] = $block->settings;
        }

        return $undo;
    }

    /** Whether two contents are the same, whatever the order of their keys: MySQL gives them back in an order of its own. */
    private static function same(mixed $a, mixed $b): bool
    {
        return self::inOrder($a) === self::inOrder($b);
    }

    private static function inOrder(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::inOrder(...), $value);
    }

    /**
     * @param  list<Block>  $blocks
     * @return list<array<string, mixed>>
     */
    private static function rowsOf(array $blocks): array
    {
        return array_map(fn (Block $block): array => $block->toArray(), $blocks);
    }

    /**
     * @param  list<Block>  $blocks
     *
     * @throws ValidationException
     */
    private static function guard(string $area, array $blocks): void
    {
        if (count($blocks) > self::MAX_BLOCKS) {
            throw ValidationException::withMessages(['blocks' => (string) __('dashboard.too_many', ['max' => self::MAX_BLOCKS])]);
        }
        $types = array_count_values(array_map(fn (Block $block): string => $block->type, $blocks));
        foreach ($types as $type => $count) {
            if ($count > 1 && BlockTypes::once($type)) {
                throw ValidationException::withMessages(['blocks' => (string) __('dashboard.only_once', ['name' => __('dashboard.blocks.'.$type.'.name'), 'area' => __('dashboard.areas.'.$area)])]);
            }
        }
    }

    /**
     * The stored blocks of the general area (0) and of the person (1), read with one query per request.
     *
     * @return array<int, array<array-key, mixed>>
     */
    private function rows(): array
    {
        $person = self::person();

        return RequestMemo::remember('dashboard|'.$person->id, function () use ($person): array {
            $rows = [];
            foreach (DashboardLayout::query()->whereNull('person_id')->orWhere('person_id', $person->id)->orderByDesc('id')->get() as $layout) {
                $rows[$layout->person_id === null ? 0 : 1] = $layout->blocks ?? [];
            }

            return $rows;
        });
    }

    /**
     * The blocks as they are stored, without what is none and without a second one of the same id.
     *
     * @param  array<array-key, mixed>  $rows
     * @return list<Block>
     */
    private static function read(array $rows): array
    {
        $blocks = [];
        foreach ($rows as $row) {
            $block = is_array($row) ? Block::fromArray($row) : null;
            if ($block !== null) {
                $blocks[$block->id] ??= $block;
            }
        }

        return array_values($blocks);
    }

    /** @return list<Block> */
    private function standard(string $area): array
    {
        if ($area !== self::PERSONAL) {
            return [];
        }
        $blocks = [];
        foreach (self::STANDARD as $type => [$x, $y, $w]) {
            if (BlockTypes::hidden($type) !== 'right') {
                $blocks[] = new Block($type, $type, $x, $y, $w, BlockTypes::of($type)['h'], true);
            }
        }

        return Grid::settle($blocks);
    }
}
