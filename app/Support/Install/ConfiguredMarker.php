<?php

namespace App\Support\Install;

/**
 * N7 (211B): the file that tells the set-up script (public/setup.php) that Kasmin is set up in this folder – while it exists,
 * the script opens nothing, even without .env (installer/kasmin-setup.php, KASMIN_CONFIGURED_MARKER: the same path). The
 * script writes it itself; an installation without the script (`kasmin:install`, the start of a container, the web
 * installer after a hand-written .env) gets it from Installer::complete(), and an installation of before N2 from
 * `kasmin:upgrade` (also the web update and the automatic update, which call it).
 */
final class ConfiguredMarker
{
    /** Relative to the folder of Kasmin, as KASMIN_CONFIGURED_MARKER of the set-up script. */
    public const string PATH = 'storage/app/private/kasmin-configured.txt';

    public static function path(): string
    {
        return base_path(self::PATH);
    }

    /** Writes the file unless it is there; returns whether it is there afterwards. A folder that cannot be written stays as it is. */
    public static function ensure(string $how): bool
    {
        $file = self::path();
        if (is_file($file)) {
            return true;
        }
        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0700, true);
        }

        return @file_put_contents($file, 'Kasmin was set up in this folder ('.$how.', '.gmdate('Y-m-d H:i').' UTC). While this file exists, public/setup.php opens nothing.'."\n") !== false;
    }
}
