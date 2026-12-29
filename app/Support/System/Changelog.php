<?php

namespace App\Support\System;

/**
 * Reads the changelog (CHANGELOG.md, "Keep a Changelog" form) and shows the part between two versions as simple,
 * safe HTML – for the update page and the mail after an automatic update.
 */
class Changelog
{
    /**
     * Everything newer than $from up to and including $to, newest first; each version under its own heading.
     */
    public static function between(string $markdown, string $from, string $to): string
    {
        $from = self::plain($from);
        $html = '';
        foreach (self::sections($markdown) as $version => $body) {
            if (version_compare($version, $from, '>') && version_compare($version, self::plain($to), '<=')) {
                $html .= '<h3 data-changelog-version="'.e($version).'">'.e($version).'</h3>'.self::html($body, 4);
            }
        }

        return $html;
    }

    /** The section of one version, without its heading. */
    public static function of(string $markdown, string $version): string
    {
        $body = self::sections($markdown)[self::plain($version)] ?? null;

        return $body === null ? '' : self::html($body, 3);
    }

    /** @return array<string, string> version => text of its section, in the order of the file (newest first) */
    public static function sections(string $markdown): array
    {
        $sections = [];
        if (preg_match_all('/^## \[(\d+\.\d+\.\d+)\][^\n]*\n(.*?)(?=^## \[|^\[[^\]]+\]: |\z)/ms', $markdown, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $m) {
                $sections[$m[1]] = trim($m[2]);
            }
        }

        return $sections;
    }

    private static function html(string $body, int $heading): string
    {
        /** @var list<array{'h'|'li'|'p', string}> $blocks */
        $blocks = [];
        $open = false; // does a line that is only text go on with the block before it? Lines are wrapped in the file.
        foreach (explode("\n", $body) as $line) {
            $line = trim($line);
            if ($line === '') {
                $open = false;
            } elseif (str_starts_with($line, '### ')) {
                $blocks[] = ['h', substr($line, 4)];
                $open = false;
            } elseif (str_starts_with($line, '- ')) {
                $blocks[] = ['li', substr($line, 2)];
                $open = true;
            } elseif ($open && $blocks !== []) {
                $blocks[count($blocks) - 1][1] .= ' '.$line;
            } else {
                $blocks[] = ['p', $line];
                $open = true;
            }
        }
        $html = '';
        foreach ($blocks as $n => [$type, $text]) {
            $html .= match ($type) {
                'h' => "<h{$heading}>".e($text)."</h{$heading}>",
                'li' => (($blocks[$n - 1][0] ?? '') === 'li' ? '' : '<ul>').'<li>'.self::inline($text).'</li>'.(($blocks[$n + 1][0] ?? '') === 'li' ? '' : '</ul>'),
                default => '<p>'.self::inline($text).'</p>',
            };
        }

        return $html;
    }

    /** Bold, code and emphasis; everything else is escaped. Links stay as text. */
    private static function inline(string $text): string
    {
        $text = e((string) preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $text));
        $text = (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
        $text = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text);

        return (string) preg_replace('/(?<![\w*])\*([^*\s][^*]*)\*(?![\w*])/', '<em>$1</em>', $text);
    }

    private static function plain(string $version): string
    {
        return (string) preg_replace('/[-+].*$/', '', ltrim($version, 'v'));
    }
}
