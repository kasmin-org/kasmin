<?php

namespace App\Support\System;

use App\Support\Audit\Audit;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What an update changes in the file .env by itself (0.47.1), so that nobody needs FTP or a shell for it. It runs in the
 * finish step of every update – the self-update, the automatic update and the upgrade in the browser after files were
 * uploaded by hand (kasmin:upgrade) – and changes nothing the second time:
 *
 * - The log (review 0.46.2 / 1B): installations from before 0.46.2 have LOG_STACK=single and LOG_LEVEL=debug, the old
 *   defaults – one file that grows for ever, with every debug message. In production exactly these values become daily and
 *   warning; any other value was chosen by somebody and stays.
 * - The one-time token of /install (review 0.46.2 / 3B): KASMIN_INSTALL_TOKEN has no use once Kasmin is installed; its line
 *   is removed (installations of 0.46.2 to 0.47.0 still have it).
 *
 * Every other byte of the file stays as it was (EnvFile). What was changed is in the report of the update (its output on
 * the page, the mail of the automatic update), in the audit log and in the log of the server – the values named are only
 * these defaults, never a secret.
 */
class EnvUpgrade
{
    /** The old defaults of the log and what they become in production. */
    public const LOG_DEFAULTS = ['LOG_STACK' => ['single', 'daily'], 'LOG_LEVEL' => ['debug', 'warning']];

    /**
     * Applies the changes; returns the lines for the report (empty when nothing changed).
     *
     * @return list<string>
     */
    public function apply(?EnvFile $file = null): array
    {
        $file ??= EnvFile::ofInstallation();
        if (! $file->exists()) {
            return []; // Docker: the configuration comes from the variables of the container
        }
        $lines = [];
        try {
            $changed = app()->isProduction() ? $file->replaceExact(self::LOG_DEFAULTS) : [];
            foreach ($changed as $change) {
                $lines[] = (string) __('system.env_upgrade.changed', $change);
            }
            $removed = $file->remove('KASMIN_INSTALL_TOKEN');
            if ($removed) {
                $lines[] = (string) __('system.env_upgrade.token_removed');
            }
            if ($changed !== [] || $removed) {
                Audit::record('system.env_updated', null, null, ['changed' => array_map(fn (array $c) => $c['name'].': '.$c['from'].' → '.$c['to'], $changed), 'removed' => $removed ? ['KASMIN_INSTALL_TOKEN'] : []], 'system');
                Log::warning('Kasmin changed the file .env: '.implode(' ', $lines));
            } elseif (app()->isProduction() && $this->stillOld($file)) {
                $lines[] = (string) __('system.env_upgrade.not_writable');
            }
        } catch (Throwable $e) {
            report($e);
            $lines[] = (string) __('system.env_upgrade.not_writable');
        }

        return $lines;
    }

    /** Whether the file still has one of the old defaults (it could not be written). */
    private function stillOld(EnvFile $file): bool
    {
        $content = (string) @file_get_contents($file->path());
        foreach (self::LOG_DEFAULTS as $name => [$old]) {
            if (preg_match('/^'.$name.'[ \t]*=[ \t]*(["\']?)'.$old.'\1[ \t]*\r?$/m', $content) === 1) {
                return true;
            }
        }

        return false;
    }
}
