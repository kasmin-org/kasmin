<?php

namespace App\Support\Dashboard;

/**
 * A block of the dashboard: what it is, where it stands on the grid (Grid), how large it is and what was set for it.
 *
 * "fit": the block is as high as its content; its height is then only the last one measured, for the order on the grid.
 */
final readonly class Block
{
    /** @param  array<string, mixed>  $settings */
    public function __construct(
        public string $id,
        public string $type,
        public int $x,
        public int $y,
        public int $w,
        public int $h,
        public bool $fit,
        public array $settings = [],
    ) {}

    /** What an id of a block or a to-do looks like: it stands in attributes and calls of the page. */
    public const string ID = '/^[a-z0-9]{1,16}$/';

    /**
     * Null for what is no block: it is left out, the others stay.
     *
     * @param  array<array-key, mixed>  $row  as it is stored
     */
    public static function fromArray(array $row): ?self
    {
        $int = fn (string $key, int $default): int => is_int($row[$key] ?? null) ? $row[$key] : $default;
        $id = $row['id'] ?? null;
        $type = $row['type'] ?? null;
        if (! is_string($id) || preg_match(self::ID, $id) !== 1 || ! is_string($type) || ! isset(BlockTypes::ALL[$type])) {
            return null;
        }
        $settings = is_array($row['settings'] ?? null) ? array_filter($row['settings'], is_string(...), ARRAY_FILTER_USE_KEY) : [];

        return (new self($id, $type, $int('x', 0), $int('y', 0), $int('w', Grid::COLUMNS), $int('h', Grid::MIN_HEIGHT), ($row['fit'] ?? true) === true, $settings))->at([]);
    }

    /** @return array{id: string, type: string, x: int, y: int, w: int, h: int, fit: bool, settings: array<string, mixed>} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'type' => $this->type] + $this->place() + ['settings' => $this->settings];
    }

    /** @return array{x: int, y: int, w: int, h: int, fit: bool} */
    public function place(): array
    {
        return ['x' => $this->x, 'y' => $this->y, 'w' => $this->w, 'h' => $this->h, 'fit' => $this->fit];
    }

    /** @param  array<string, mixed>  $settings */
    public function withSettings(array $settings): self
    {
        return new self($this->id, $this->type, $this->x, $this->y, $this->w, $this->h, $this->fit, $settings);
    }

    /**
     * On another place, within the limits of the grid; what is not given stays.
     *
     * @param  array<array-key, mixed>  $place
     */
    public function at(array $place): self
    {
        $int = fn (string $key, int $now): int => is_int($place[$key] ?? null) ? $place[$key] : $now;
        $w = min(Grid::COLUMNS, max(Grid::MIN_WIDTH, $int('w', $this->w)));

        return new self($this->id, $this->type, min(Grid::COLUMNS - $w, max(0, $int('x', $this->x))), min(Grid::MAX_ROW, max(0, $int('y', $this->y))), $w,
            min(Grid::MAX_HEIGHT, max(Grid::MIN_HEIGHT, $int('h', $this->h))), is_bool($place['fit'] ?? null) ? $place['fit'] : $this->fit, $this->settings);
    }

    /** The title given to the block, or null for the name of its type. */
    public function title(): ?string
    {
        $title = $this->settings['title'] ?? null;

        return is_string($title) && $title !== '' ? $title : null;
    }

    /** A number of the settings, never beyond what can be set (BlockTypes). */
    public function int(string $key, int $default, int $most): int
    {
        return is_int($this->settings[$key] ?? null) ? min($most, max(1, $this->settings[$key])) : $default;
    }

    public function text(string $key): string
    {
        return is_string($this->settings[$key] ?? null) ? $this->settings[$key] : '';
    }

    /** Whom a block "counter" counts (BlockTypes::COUNTS). */
    public function count(): string
    {
        return $this->text('count') !== '' ? $this->text('count') : 'members';
    }

    /**
     * The entries of a list of the block (to-dos, links). One that is not complete is left out, and so is a link whose address the
     * page must not open, whatever way it came into the database.
     *
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        $items = [];
        foreach (is_array($this->settings['items'] ?? null) ? $this->settings['items'] : [] as $item) {
            $text = fn (string $key): string => is_array($item) && is_string($item[$key] ?? null) ? $item[$key] : '';
            if ($this->type === 'links' && $text('label') !== '' && preg_match(BlockTypes::URL, $text('url')) === 1) {
                $items[] = ['label' => $text('label'), 'url' => $text('url')];
            } elseif ($this->type === 'todo' && $text('text') !== '' && preg_match(self::ID, $text('id')) === 1) {
                $items[$text('id')] ??= ['id' => $text('id'), 'text' => $text('text'), 'done' => is_array($item) && ($item['done'] ?? false) === true];
            }
        }

        return array_values($items);
    }
}
