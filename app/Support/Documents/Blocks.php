<?php

namespace App\Support\Documents;

/**
 * Package 20: the blocks of a template for invoices and letters. A template is a list of blocks, each a type and its
 * settings ("data"), as the Filament builder stores them. Every block has the same settings of its place on the page
 * (width in the row, alignment, space before and after, or a fixed position in millimetres from the edge of the paper)
 * and its own ones. normalise() turns whatever was stored or typed into known keys with values in their ranges, so the
 * renderer never sees a value it does not expect (the API and old versions of a template included).
 */
final class Blocks
{
    /** The kinds of templates: an invoice (also credit note, payment reminder) or a letter. */
    public const array KINDS = ['invoice', 'letter'];

    /** @var array<string, list<string>> type => kinds it may be used in */
    public const array TYPES = [
        'letterhead' => ['invoice', 'letter'],
        'text' => ['invoice', 'letter'],
        'image' => ['invoice', 'letter'],
        'address' => ['invoice', 'letter'],
        'details' => ['invoice', 'letter'],
        'invoice_details' => ['invoice'],
        'invoice_lines' => ['invoice'],
        'payment' => ['invoice'],
        'girocode' => ['invoice'],
        'swiss_qr' => ['invoice'],
        'payslip_at' => ['invoice'],
        'letter_body' => ['letter'],
        'spacer' => ['invoice', 'letter'],
        'divider' => ['invoice', 'letter'],
        'page_break' => ['invoice', 'letter'],
    ];

    /** The blocks that sit at the bottom of the last page (a payment part or a slip): at most one per template. */
    public const array BOTTOM = ['swiss_qr', 'payslip_at'];

    /** Widths of a block in a row: blocks with less than the full width that follow each other share one row. */
    public const array WIDTHS = ['full' => 100, '3/4' => 75, '2/3' => 66.667, '1/2' => 50, '1/3' => 33.333, '1/4' => 25];

    /** The settings every block has. */
    private const array COMMON = ['width' => 'full', 'align' => '', 'space_before' => 0, 'space_after' => 0, 'position' => 'flow', 'x' => 20, 'y' => 20, 'box_width' => 80];

    /** @var array<string, array<string, mixed>> the own settings of each type with their defaults */
    private const array DEFAULTS = [
        'letterhead' => ['logo' => false, 'logo_width' => 40, 'color' => '#1da029'],
        'text' => ['content' => '', 'style' => 'normal', 'size' => null, 'bold' => false, 'italic' => false, 'color' => '', 'remove_empty_lines' => true],
        'image' => ['source' => 'logo', 'file' => null, 'image_width' => 40],
        'address' => ['placement' => 'flow', 'window_x' => 20, 'window_y' => 45, 'sender_line' => true, 'sender_text' => ''],
        'details' => ['rows' => []],
        'invoice_details' => [],
        'invoice_lines' => [],
        'payment' => ['girocode' => true, 'bank_details' => true],
        'girocode' => ['qr_size' => 34, 'caption' => true],
        'swiss_qr' => ['separator' => 'scissors'],
        'payslip_at' => PaySlipAt::DEFAULTS,
        'letter_body' => ['subject' => true, 'enclosures' => true],
        'spacer' => ['height' => 10],
        'divider' => ['thickness' => 0.3, 'color' => '#999999'],
        'page_break' => [],
    ];

    /** Ranges of the numbers, in millimetres unless said otherwise. */
    private const array RANGES = [
        'space_before' => [0, 200], 'space_after' => [0, 200], 'x' => [0, 210], 'y' => [0, 297], 'box_width' => [5, 210],
        'logo_width' => [5, 170], 'image_width' => [5, 170], 'window_x' => [0, 125], 'window_y' => [0, 250], 'size' => [5, 30],
        'height' => [1, 250], 'qr_size' => [20, 60], 'thickness' => [0.1, 3], 'form_top' => [0, 200], 'offset_x' => [-30, 30], 'offset_y' => [-30, 30],
        'char_pitch' => [1.5, 6], 'line_pitch' => [2, 10], 'font_size' => [6, 14], 'right_x' => [0, 200], 'receipt_x' => [0, 150], 'grid_top' => [0, 100],
    ];

    /** @return list<string> the types of blocks a template of this kind may have */
    public static function typesFor(string $kind): array
    {
        return array_keys(array_filter(self::TYPES, fn (array $kinds) => in_array($kind, $kinds, true)));
    }

    /** @return array<string, mixed> the settings of a new block of this type */
    public static function defaults(string $type): array
    {
        return self::COMMON + (self::DEFAULTS[$type] ?? []);
    }

    /**
     * The blocks as they are rendered: unknown types and types of the other kind left out, every setting known and in its
     * range, texts as text.
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function normalise(mixed $blocks, string $kind): array
    {
        $result = [];
        foreach (is_array($blocks) ? $blocks : [] as $block) {
            if (! is_array($block) || ! is_string($block['type'] ?? null) || ! in_array($kind, self::TYPES[$block['type']] ?? [], true)) {
                continue;
            }
            $type = $block['type'];
            $result[] = ['type' => $type, 'data' => self::data($type, is_array($block['data'] ?? null) ? $block['data'] : [])];
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    private static function data(string $type, array $data): array
    {
        $clean = [];
        foreach (self::defaults($type) as $key => $default) {
            $value = $data[$key] ?? $default;
            $clean[$key] = match (true) {
                $key === 'rows' => self::rows($value),
                $key === 'fields' => PaySlipAt::fields($value),
                is_bool($default) => (bool) $value,
                is_int($default), is_float($default), $key === 'size' => self::number($key, $value, $default),
                default => self::text($key, $value, $default),
            };
        }

        return $clean;
    }

    private static function number(string $key, mixed $value, mixed $default): int|float|null
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return is_int($default) || is_float($default) ? $default : null;
        }
        [$min, $max] = self::RANGES[$key] ?? [-1000, 1000];

        return max($min, min($max, round((float) $value, 3) + 0));
    }

    private static function text(string $key, mixed $value, mixed $default): ?string
    {
        if (! is_scalar($value) && $value !== null) {
            return is_string($default) ? $default : null;
        }
        $text = $value === null ? null : (string) $value;
        $allowed = match ($key) {
            'width' => array_keys(self::WIDTHS),
            'align' => ['', 'left', 'center', 'right'],
            'position' => ['flow', 'fixed'],
            'style' => ['normal', 'heading', 'small'],
            'source' => ['logo', 'upload'],
            'placement' => ['flow', 'window_left', 'window_right', 'custom'],
            'separator' => ['scissors', 'line', 'none'],
            'purpose' => ['reference', 'number'],
            default => null,
        };
        if ($allowed !== null) {
            return in_array($text, $allowed, true) ? $text : (is_string($default) ? $default : null);
        }
        if ($key === 'color') {
            return $text !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $text) === 1 ? $text : (is_string($default) ? $default : '');
        }
        if ($key === 'file') {
            return $text !== null && Images::isStored($text) ? $text : null;
        }

        return mb_substr((string) $text, 0, 5000);
    }

    /** @return list<array{label: string, value: string}> */
    private static function rows(mixed $rows): array
    {
        $clean = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row)) {
                $clean[] = ['label' => mb_substr(is_scalar($row['label'] ?? null) ? (string) $row['label'] : '', 0, 200), 'value' => mb_substr(is_scalar($row['value'] ?? null) ? (string) $row['value'] : '', 0, 500)];
            }
        }

        return array_slice($clean, 0, 30);
    }
}
