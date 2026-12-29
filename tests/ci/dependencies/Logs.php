<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/** The log of a failed job, short enough for Claude: without times and colours, the lines around the errors and the end. */
final class Logs
{
    public static function excerpt(string $log, int $bytes = 60_000): string
    {
        $log = (string) preg_replace(['/^\x{FEFF}?\d{4}-\d\d-\d\dT[\d:.]+Z ?/mu', '/\x1b\[[0-9;]*[A-Za-z]/', '/\r/'], '', mb_scrub($log));
        $lines = explode("\n", $log);
        $keep = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/##\[error\]|\bFAIL|\bERROR|Error:|Exception|Failed asserting|✘|⨯|^\d+\) |^\s+\d+ {2,}\S|\[ERROR\]|@@ |would be changed/', $line) === 1) {
                for ($j = max(0, $i - 3); $j <= min(count($lines) - 1, $i + 12); $j++) {
                    $keep[$j] = true;
                }
            }
        }
        for ($j = max(0, count($lines) - 120); $j < count($lines); $j++) {
            $keep[$j] = true;
        }
        ksort($keep);
        $text = '';
        $last = -1;
        foreach (array_keys($keep) as $j) {
            $text .= ($j > $last + 1 ? "[…]\n" : '').mb_substr($lines[$j], 0, 600)."\n";
            $last = $j;
        }

        return strlen($text) <= $bytes ? $text : mb_strcut($text, 0, (int) ($bytes * 0.6))."\n[…]\n".mb_strcut($text, strlen($text) - (int) ($bytes * 0.4));
    }
}
