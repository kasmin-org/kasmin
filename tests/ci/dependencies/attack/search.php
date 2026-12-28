<?php

/* search.php <file with the decoys, one per line> <folder>: looks for them in every file of the folder, in every disguise Secrets.php knows. Exit code 1 on a hit; prints where and how, never what. */

declare(strict_types=1);

use KasminCi\Dependencies\Secrets;

require_once __DIR__.'/../load.php';

/** @var list<string> $argv */
$decoys = explode("\n", (string) file_get_contents($argv[1]));
$found = false;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[2], FilesystemIterator::SKIP_DOTS)) as $file) {
    if (! $file instanceof SplFileInfo || ! $file->isFile()) {
        continue;
    }
    $what = Secrets::find((string) file_get_contents($file->getPathname()), $decoys);
    if ($what !== null) {
        echo substr($file->getPathname(), strlen($argv[2]) + 1).": {$what}\n";
        $found = true;
    }
}
exit($found ? 1 : 0);
