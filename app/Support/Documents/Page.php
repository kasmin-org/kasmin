<?php

namespace App\Support\Documents;

/**
 * The page settings of a template – font, size, margins, header and footer, fold marks. The paper is A4.
 *
 * @phpstan-type PageSettings array{font: string, font_size: float, margin_top: float, margin_right: float, margin_bottom: float, margin_left: float, header: bool, header_text: string, header_logo: bool, header_align: string, footer: bool, footer_text: string, footer_align: string, fold_marks: bool}
 */
final class Page
{
    /** @var array<string, string> font => CSS of the font; DejaVu has the characters of all European languages. */
    public const array FONTS = [
        'dejavu_sans' => 'DejaVu Sans, sans-serif',
        'dejavu_serif' => 'DejaVu Serif, serif',
        'dejavu_mono' => 'DejaVu Sans Mono, monospace',
    ];

    /** The settings of a new template: those of the invoices and letters from before the templates could be edited. */
    public const array DEFAULTS = [
        'font' => 'dejavu_sans', 'font_size' => 10, 'margin_top' => 22, 'margin_right' => 20, 'margin_bottom' => 28, 'margin_left' => 20,
        'header' => false, 'header_text' => '', 'header_logo' => false, 'header_align' => 'right',
        'footer' => true, 'footer_text' => '{{ organisation.footer }}', 'footer_align' => 'center', 'fold_marks' => false,
    ];

    public const float WIDTH = 210;

    public const float HEIGHT = 297;

    /** @return PageSettings */
    public static function normalise(mixed $page): array
    {
        $page = is_array($page) ? $page : [];
        $number = fn (string $key, float $min, float $max): float => is_numeric($page[$key] ?? null) ? max($min, min($max, round((float) $page[$key], 2))) : (float) self::DEFAULTS[$key];
        /** @param list<string> $allowed */
        $choice = fn (string $key, array $allowed): string => is_string($page[$key] ?? null) && in_array($page[$key], $allowed, true) ? $page[$key] : (string) self::DEFAULTS[$key];
        $text = fn (string $key): string => is_scalar($page[$key] ?? null) ? mb_substr((string) $page[$key], 0, 2000) : (string) self::DEFAULTS[$key];
        $flag = fn (string $key): bool => array_key_exists($key, $page) ? (bool) $page[$key] : (bool) self::DEFAULTS[$key];

        return [
            'font' => $choice('font', array_keys(self::FONTS)),
            'font_size' => $number('font_size', 6, 16),
            'margin_top' => $number('margin_top', 5, 80),
            'margin_right' => $number('margin_right', 5, 60),
            'margin_bottom' => $number('margin_bottom', 5, 80),
            'margin_left' => $number('margin_left', 5, 60),
            'header' => $flag('header'),
            'header_text' => $text('header_text'),
            'header_logo' => $flag('header_logo'),
            'header_align' => $choice('header_align', ['left', 'center', 'right']),
            'footer' => $flag('footer'),
            'footer_text' => $text('footer_text'),
            'footer_align' => $choice('footer_align', ['left', 'center', 'right']),
            'fold_marks' => $flag('fold_marks'),
        ];
    }
}
