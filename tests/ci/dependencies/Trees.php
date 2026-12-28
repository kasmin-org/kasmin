<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Two installations made by Composer and npm, and how they differ, byte by byte. This is the only thing the review knows about an update:
 * what is not in the new installation does not exist, and what was not in the old one is new.
 *
 * @phpstan-type Difference array{path: string, old: string, new: string}
 */
final class Trees
{
    /** Where Composer and npm put packages, and everything they make beside them. */
    private const array ROOTS = ['vendor', 'node_modules'];

    /**
     * Every file and link with all that can differ. A folder has no content of its own.
     *
     * @return array<string, string> path => "file 644 1200 bytes, SHA-256 …", "link to …"
     */
    public static function read(string $dir): array
    {
        $tree = [];
        foreach (self::ROOTS as $root) {
            foreach (is_dir("{$dir}/{$root}") ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$dir}/{$root}", FilesystemIterator::SKIP_DOTS)) : [] as $file) {
                if (! $file instanceof SplFileInfo) {
                    continue;
                }
                $path = $file->getPathname();
                $tree[substr($path, strlen($dir) + 1)] = match (true) {
                    $file->isLink() => 'link to '.readlink($path),
                    $file->isFile() => sprintf('file %o %d bytes, SHA-256 %s', $file->getPerms() & 0777, $file->getSize(), hash_file('sha256', $path)),
                    default => 'neither a file nor a link',
                };
            }
        }
        ksort($tree, SORT_STRING);

        return $tree;
    }

    /**
     * @param  array<string, string>  $old
     * @param  array<string, string>  $new
     * @param  array<string, string>|null  $known  an installation somebody has read already: what the update makes the same as there is not shown again
     * @return list<Difference> '' = not there
     */
    public static function differences(array $old, array $new, ?array $known = null): array
    {
        $differences = [];
        $paths = array_map(strval(...), array_keys($old + $new));
        sort($paths, SORT_STRING);
        foreach ($paths as $path) {
            $difference = ['path' => $path, 'old' => $old[$path] ?? '', 'new' => $new[$path] ?? ''];
            if ($difference['old'] !== $difference['new'] && ($known === null || $difference['new'] !== ($known[$path] ?? ''))) {
                $differences[] = $difference;
            }
        }

        return $differences;
    }

    /** The folder of the package a path belongs to, for headings and sums only. */
    public static function package(string $path): string
    {
        return preg_match('~^(vendor/[^/]+/[^/]+|(?:.*/)?node_modules/(?:@[^/]+/)?[^/]+)/~', $path, $match) === 1 ? $match[1] : dirname($path);
    }
}
