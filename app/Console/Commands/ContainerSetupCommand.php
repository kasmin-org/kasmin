<?php

namespace App\Console\Commands;

use App\Http\Controllers\InstallController;
use App\Support\Install\EnvConfig;
use App\Support\Install\InstallationRefused;
use App\Support\Install\InstallationRequest;
use App\Support\Install\Installer;
use App\Support\Install\InstallToken;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\Schema\Tables;
use App\Support\Settings;
use Illuminate\Console\Command;

/**
 * Runs at every start of the container: installs Kasmin into an empty database (if the administrator is given by
 * variables), upgrades an older database, and reports variables that differ from the database or are no longer read.
 */
class ContainerSetupCommand extends Command
{
    protected $signature = 'kasmin:container:setup {--public-url : only print the public URL from the database (or the variable before the set-up)}';

    protected $description = 'Set-up, upgrade and configuration check at the start of the container';

    /**
     * The answer of the web installer to begin with ("No, only invoices"): the accounting is switched on in the
     * interface by whoever needs it. The currency follows the country, as in the installers.
     */
    private const array ACCOUNTING = ['accounting' => false];

    public function handle(SchemaGuard $guard, Installer $installer, EnvConfig $env): int
    {
        $status = $guard->status(fresh: true);
        if ($this->option('public-url')) {
            $stored = in_array($status, [SchemaStatus::Ok, SchemaStatus::UpgradeRequired], true) ? Settings::get('public_url') : null;
            $this->line((string) ($stored ?: EnvConfig::value('KASMIN_PUBLIC_URL')));

            return self::SUCCESS;
        }
        foreach (EnvConfig::removed() as $line) {
            $this->warn('[kasmin] '.$line);
        }
        if ($status === SchemaStatus::DatabaseNewer) {
            $this->error('The database belongs to a newer version of Kasmin. Use a newer image.');

            return self::FAILURE;
        }
        if ($status === SchemaStatus::DatabaseTooOld) {
            $this->error('[kasmin] '.__('system.schema.text.database_too_old'));

            return self::FAILURE;
        }
        if ($status === SchemaStatus::Unreachable) {
            // Never install into a database that does not answer – it is no empty one.
            $this->error('[kasmin] The database does not answer (connection or login refused). Check DB_HOST, DB_DATABASE, DB_USERNAME and DB_PASSWORD.');

            return self::FAILURE;
        }
        if ($status === SchemaStatus::NotInstalled) {
            foreach ($problems = EnvConfig::problems() as $problem) {
                $this->error('[kasmin] '.$problem);
            }
            if ($problems !== []) {
                return self::FAILURE;
            }
            $email = EnvConfig::value('KASMIN_ADMIN_EMAIL');
            $organisation = EnvConfig::value('KASMIN_ORGANISATION');
            // Never install by itself next to another installation of Kasmin – above all the one
            // of this container after DB_PREFIX was changed: it would start empty, and the data would seem lost. Nor into
            // tables that are in the way. /install says the same.
            $tables = Tables::beforeInstallation();
            $none = (string) __('install.prefix.none');
            $notes = [];
            if ($tables['conflicting'] !== []) {
                $notes[] = __('install.tables.conflicting', ['count' => count($tables['conflicting']), 'tables' => InstallController::names($tables['conflicting']), 'prefix' => $tables['prefix'] === '' ? $none : $tables['prefix']]);
            }
            if ($tables['installations'] !== []) {
                $notes[] = __('install.tables.installations', ['prefixes' => implode(', ', array_map(fn (string $p): string => $p === '' ? $none : $p, $tables['installations']))]);
            }
            foreach ($notes as $note) {
                $this->warn('[kasmin] '.$note);
            }
            if ($notes !== [] && $email !== null && $organisation !== null) {
                $url = EnvConfig::value('KASMIN_PUBLIC_URL') ?? config('app.url');
                $this->warn('[kasmin] Not installed by itself because of the note above (DB_PREFIX: '.($tables['prefix'] === '' ? $none : $tables['prefix']).'): correct DB_PREFIX, or install in the browser: '
                    .rtrim(is_string($url) ? $url : '', '/').'/install?token='.app(InstallToken::class)->expected());

                return self::SUCCESS;
            }
            if ($email === null || $organisation === null) {
                // 0.46.2: /install needs the one-time token; the log shows the address with it.
                $this->line('[kasmin] Not installed yet: open '.rtrim((string) (EnvConfig::value('KASMIN_PUBLIC_URL') ?: config('app.url')), '/').'/install?token='.app(InstallToken::class)->expected().' in the browser, or set KASMIN_ORGANISATION and KASMIN_ADMIN_EMAIL.');

                return self::SUCCESS;
            }
            $locale = EnvConfig::value('KASMIN_LOCALE') ?? 'en';
            // The same service as the web installer and kasmin:install.
            try {
                $installer->complete(new InstallationRequest($organisation, $locale, EnvConfig::value('KASMIN_ADMIN_FIRST_NAME') ?? 'Kasmin',
                    EnvConfig::value('KASMIN_ADMIN_LAST_NAME') ?? 'Administrator', $email,
                    EnvConfig::value('KASMIN_TEMPLATE') ?? 'camp', self::ACCOUNTING, publicUrl: EnvConfig::value('KASMIN_PUBLIC_URL'),
                    country: EnvConfig::value('KASMIN_ORGANISATION_COUNTRY')));
            } catch (InstallationRefused $e) {
                $this->error('[kasmin] '.$e->getMessage());

                return self::FAILURE;
            }
            $this->line('[kasmin] Installed. The variables were written to the database; from now on only the database counts.');

            return self::SUCCESS;
        }
        if ($status === SchemaStatus::UpgradeRequired) {
            if (! filter_var(EnvConfig::value('KASMIN_AUTO_UPGRADE') ?? 'true', FILTER_VALIDATE_BOOLEAN)) {
                $this->warn('[kasmin] The database needs an upgrade: run "php artisan kasmin:upgrade" (KASMIN_AUTO_UPGRADE is off).');

                return self::SUCCESS;
            }
            $this->line('[kasmin] Upgrading the database (with backup) …');
            if ($this->call('kasmin:upgrade') !== self::SUCCESS) {
                return self::FAILURE;
            }
        }
        foreach ($env->differences() as $difference) {
            $this->warn('[kasmin] WARNING: '.$difference.' The variable is ignored; change the value in the admin interface or correct the variable.');
        }

        return self::SUCCESS;
    }
}
