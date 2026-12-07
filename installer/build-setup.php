<?php

/*
 * N2 (D): builds the set-up script of a release – installer/kasmin-setup.php with the requirements (requirements.json) and the
 * texts of the pages (lang/de/setup.php, lang/en/setup.php) of this version built in, so that the one file needs nothing else.
 * Used by the release workflow (.github/workflows/release.yml) before the script is signed, and by the tests.
 *
 *   php installer/build-setup.php <output file>
 *
 * Plain PHP of the repository, no dependency: the release job that signs runs no code of third parties.
 */

declare(strict_types=1);

$out = $argv[1] ?? '';
if ($out === '') {
    fwrite(STDERR, "Usage: php installer/build-setup.php <output file>\n");
    exit(1);
}
$root = dirname(__DIR__);
$script = (string) file_get_contents($root.'/installer/kasmin-setup.php');
$requirements = json_decode((string) file_get_contents($root.'/requirements.json'), true, 8, JSON_THROW_ON_ERROR);
$texts = ['de' => require $root.'/lang/de/setup.php', 'en' => require $root.'/lang/en/setup.php'];
foreach ($texts as $lang => $list) {
    array_walk_recursive($list, static function (mixed $value) use ($lang): void {
        if (! is_string($value)) {
            fwrite(STDERR, "lang/{$lang}/setup.php may only hold strings.\n");
            exit(1);
        }
    });
}
// A PHP literal on one line (a constant may only hold arrays and scalars): strings in double quotes with their line breaks escaped.
$export = static function (mixed $value) use (&$export): string {
    if (is_array($value)) {
        $items = [];
        foreach ($value as $key => $item) {
            $items[] = (is_int($key) ? $key : $export($key)).' => '.$export($item);
        }

        return '['.implode(', ', $items).']';
    }

    return match (true) {
        is_string($value) => '"'.addcslashes($value, "\0..\37\"\\$").'"',
        is_bool($value) => $value ? 'true' : 'false',
        is_int($value), is_float($value) => (string) $value,
        default => 'null',
    };
};
$replace = [
    'const KASMIN_BUILT_REQUIREMENTS = null;' => 'const KASMIN_BUILT_REQUIREMENTS = '.$export($requirements).';',
    'const KASMIN_BUILT_TEXTS = null;' => 'const KASMIN_BUILT_TEXTS = '.$export($texts).';',
];
foreach ($replace as $line => $built) {
    if (substr_count($script, $line) !== 1) {
        fwrite(STDERR, "The line \"{$line}\" must be in installer/kasmin-setup.php exactly once.\n");
        exit(1);
    }
    $script = str_replace($line, $built, $script);
}
if (file_put_contents($out, $script) === false) {
    fwrite(STDERR, "Cannot write {$out}.\n");
    exit(1);
}
echo "Built {$out}.\n";
