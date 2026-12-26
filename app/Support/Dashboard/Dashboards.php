<?php

namespace App\Support\Dashboard;

use App\Models\DashboardLayout;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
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
 * @phpstan-type Undo array{area: string, before: list<array<string, mixed>>, added: list<string>, places: array<string, array{x: int, y: int, w: int, h: int, fit: bool}>}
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

        return $stored !== null ? self::read($stored) : $this->standard($area);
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
     * What was set in the dialog of a block.
     *
     * @param  array<array-key, mixed>  $input
     * @return Undo
     */
    public function configure(string $area, string $id, array $input): array
    {
        return $this->update($area, $id, fn (Block $block): array => BlockTypes::settings($block->type, $input));
    }

    /**
     * Changes the settings of one block, read again at this moment: two ticks right after each other both count.
     *
     * @param  Closure(Block): array<string, mixed>  $settings
     * @return Undo
     */
    public function update(string $area, string $id, Closure $settings): array
    {
        return $this->change($area, fn (array $blocks): array => array_map(fn (Block $block): Block => $block->id === $id ? $block->withSettings($settings($block)) : $block, $blocks));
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
     * Takes a change back: what was removed or set comes back, what was added goes; what was changed elsewhere meanwhile stays.
     *
     * @param  array<string, mixed>  $undo  from one of the changes above
     */
    public function restore(array $undo): void
    {
        $area = is_string($undo['area'] ?? null) ? $undo['area'] : '';
        $places = is_array($undo['places'] ?? null) ? $undo['places'] : [];
        $added = is_array($undo['added'] ?? null) ? $undo['added'] : [];
        $before = [];
        foreach (is_array($undo['before'] ?? null) ? $undo['before'] : [] as $row) {
            $block = is_array($row) ? Block::fromArray($row) : null;
            if ($block !== null) {
                $before[$block->id] = $block;
            }
        }
        $this->change($area, function (array $blocks) use ($before, $added, $places): array {
            $back = [];
            foreach ($blocks as $block) {
                if (! in_array($block->id, $added, true)) {
                    $back[$block->id] = $block;
                }
            }
            $back = array_values(array_replace($back, $before));

            return array_slice(array_map(fn (Block $block): Block => $block->at(is_array($places[$block->id] ?? null) ? $places[$block->id] : []), $back), 0, self::MAX_BLOCKS);
        });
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
            $before = $layout->exists ? self::read($layout->blocks) : $this->standard($area);
            $after = Grid::settle($change($before));
            $rows = array_map(fn (Block $block): array => $block->toArray(), $after);
            if ($rows === array_map(fn (Block $block): array => $block->toArray(), $this->standard($area))) {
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
     * Only what the change touched: the entry waits in the session (Undo).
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
        $touched = $places = [];
        foreach ($before as $block) {
            $same = $now[$block->id] ?? null;
            unset($now[$block->id]);
            $places[$block->id] = $block->place();
            if ($same === null || $same->settings !== $block->settings) {
                $touched[] = $block->toArray();
            }
        }

        return ['area' => $area, 'before' => $touched, 'added' => array_map(strval(...), array_keys($now)), 'places' => $places];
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
                $rows[$layout->person_id === null ? 0 : 1] = $layout->blocks;
            }

            return $rows;
        });
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return list<Block>
     */
    private static function read(array $rows): array
    {
        return array_values(array_filter(array_map(fn (mixed $row): ?Block => is_array($row) ? Block::fromArray($row) : null, $rows)));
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
