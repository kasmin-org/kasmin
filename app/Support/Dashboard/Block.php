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

    /** @param  array<array-key, mixed>  $row  as it is stored */
    public static function fromArray(array $row): ?self
    {
        $int = fn (string $key, int $default): int => is_int($row[$key] ?? null) ? $row[$key] : $default;
        $id = $row['id'] ?? null;
        $type = $row['type'] ?? null;
        // A block of a version that is not installed any more is left out, the others stay.
        if (! is_string($id) || ! is_string($type) || ! isset(BlockTypes::ALL[$type])) {
            return null;
        }
        $settings = is_array($row['settings'] ?? null) ? array_filter($row['settings'], is_string(...), ARRAY_FILTER_USE_KEY) : [];

        return new self($id, $type, $int('x', 0), $int('y', 0), $int('w', Grid::COLUMNS), $int('h', Grid::MIN_HEIGHT), ($row['fit'] ?? true) === true, $settings);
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

    public function int(string $key, int $default): int
    {
        return is_int($this->settings[$key] ?? null) ? $this->settings[$key] : $default;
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
     * The entries of a list of the block (to-dos, links).
     *
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        $items = [];
        foreach (is_array($this->settings['items'] ?? null) ? $this->settings['items'] : [] as $item) {
            if (is_array($item)) {
                $items[] = array_filter($item, is_string(...), ARRAY_FILTER_USE_KEY);
            }
        }

        return $items;
    }
}
