<?php

namespace App\Support\Dashboard;

/**
 * The grid of the dashboard: twelve columns and as many rows as the blocks need. Blocks never overlap and never float: each stands
 * directly below what is above it, so nobody has to close gaps – also not where a block is hidden from the viewer.
 *
 *   +-------+---------------+       A block put between two others pushes the lower one down;
 *   | tasks | next events   |       taken away, everything below moves up.
 *   +-------+-------+-------+
 *   | notes         | links |
 *   +---------------+-------+
 *
 * resources/js/dashboard.js does the same in the browser while a block is dragged.
 */
final class Grid
{
    public const int COLUMNS = 12;

    /** Narrower than a quarter of the page nothing can be read. */
    public const int MIN_WIDTH = 3;

    public const int MIN_HEIGHT = 3;

    public const int MAX_HEIGHT = 60;

    /** No block starts further down (20 blocks of the greatest height). */
    public const int MAX_ROW = 1200;

    /**
     * The blocks in reading order (row by row, from the left), each moved up as far as it goes.
     *
     * @param  list<Block>  $blocks
     * @return list<Block>
     */
    public static function settle(array $blocks): array
    {
        usort($blocks, self::order(...));
        $filled = array_fill(0, self::COLUMNS, 0); // the first free row of every column
        $settled = [];
        foreach ($blocks as $block) {
            $columns = range($block->x, $block->x + $block->w - 1);
            $y = max(array_map(fn (int $column): int => $filled[$column] ?? 0, $columns));
            foreach ($columns as $column) {
                $filled[$column] = $y + $block->h;
            }
            $settled[] = $block->at(['y' => $y]);
        }
        usort($settled, self::order(...));

        return $settled;
    }

    /**
     * Where a new block of this width goes: as far up as there is room below the others, on the left first.
     *
     * @param  list<Block>  $blocks
     * @return array{x: int, y: int}
     */
    public static function free(array $blocks, int $width): array
    {
        $filled = array_fill(0, self::COLUMNS, 0);
        foreach ($blocks as $block) {
            for ($column = $block->x; $column < $block->x + $block->w; $column++) {
                $filled[$column] = max($filled[$column] ?? 0, $block->y + $block->h);
            }
        }
        $best = null;
        for ($x = 0; $x <= self::COLUMNS - $width; $x++) {
            $y = max([0, ...array_slice($filled, $x, $width)]);
            if ($best === null || $y < $best['y']) {
                $best = ['x' => $x, 'y' => $y];
            }
        }

        return $best ?? ['x' => 0, 'y' => 0];
    }

    private static function order(Block $a, Block $b): int
    {
        return [$a->y, $a->x] <=> [$b->y, $b->x];
    }
}
