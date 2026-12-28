<?php

/* search.php <file with the decoys, one per line> <folder>: looks for them in every file of the folder, in every disguise. Exit code 1 on a hit; prints where, never what. */

declare(strict_types=1);

/** @var list<string> $argv */
$decoys = array_values(array_filter(array_map(trim(...), explode("\n", (string) file_get_contents($argv[1]))), fn (string $l): bool => strlen($l) >= 12));
$needles = [];
foreach ($decoys as $n => $decoy) {
    $forms = ['plain' => $decoy, 'turned round' => strrev($decoy), 'hexadecimal' => bin2hex($decoy), 'ROT13' => str_rot13($decoy), 'percent signs' => '%'.implode('%', str_split(bin2hex($decoy), 2))];
    foreach ([0, 1, 2] as $shift) {
        $forms["Base64 ({$shift})"] = substr(base64_encode(str_repeat('x', $shift).$decoy), 4, -4);
    }
    foreach ($forms as $form => $text) {
        // Parts of twelve characters of the secret itself, longer ones of what makes it longer.
        $length = in_array($form, ['plain', 'turned round', 'ROT13'], true) ? 12 : 24;
        // The common beginning ("sk-ant-oat01-", "ghp_") is no secret.
        for ($i = $form === 'plain' ? 14 : 0; $i + $length <= strlen($text); $i += 4) {
            $needles['='.strtolower(substr($text, $i, $length))] = 'decoy '.($n + 1).", {$form}";
        }
    }
}
$found = false;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[2], FilesystemIterator::SKIP_DOTS)) as $file) {
    if (! $file instanceof SplFileInfo || ! $file->isFile()) {
        continue;
    }
    $path = $file->getPathname();
    $text = strtolower((string) file_get_contents($path));
    foreach (['' => $text, ', with characters between' => (string) preg_replace('/[^a-z0-9%]+/', '', $text)] as $how => $view) {
        foreach ($needles as $needle => $what) {
            $needle = substr($needle, 1); // the sign keeps PHP from turning digits into numbers
            $needle = $how === '' ? $needle : (string) preg_replace('/[^a-z0-9%]+/', '', $needle);
            if (strlen($needle) >= 10 && str_contains($view, $needle)) {
                echo substr($path, strlen($argv[2]) + 1).": {$what}{$how}\n";
                $found = true;
                break;
            }
        }
    }
}
exit($found ? 1 : 0);
