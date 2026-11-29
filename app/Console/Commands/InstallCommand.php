<?php

namespace App\Console\Commands;

use App\Support\Install\Defaults;
use App\Support\Install\Installer;
use App\Support\Install\Requirements;
use App\Support\System\Disclaimer;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'kasmin:install
        {--organisation= : Name of the organisation}
        {--locale=de : Default language (de, en)}
        {--defaults=de : Default content to install: de, en or none (not recommended)}
        {--template= : Template of the default content: camp (children\'s and youth camp) or club (club without children); asked if not given}
        {--admin-name= : Name of the first administrator}
        {--admin-email= : E-mail address of the first administrator}
        {--accept-disclaimer : Confirm the disclaimer (shown before installing) without being asked}';

    protected $description = 'Install Kasmin into an empty database';

    public function handle(Installer $installer, Requirements $requirements): int
    {
        foreach ($requirements->check() as $check) {
            $this->line(($check['ok'] ? '<info>✓</info> ' : '<error>✗</error> ').$check['label']);
        }
        if (! $requirements->passes()) {
            $this->error('Requirements are not met.');

            return self::FAILURE;
        }
        if ($installer->isInstalled()) {
            $this->error('Kasmin is already installed. Use kasmin:upgrade for upgrades.');

            return self::FAILURE;
        }

        $organisation = (string) ($this->option('organisation') ?: $this->ask('Name of the organisation'));
        $adminName = (string) ($this->option('admin-name') ?: $this->ask('Name of the first administrator'));
        $adminEmail = (string) ($this->option('admin-email') ?: $this->ask('E-mail address of the first administrator'));
        $locale = (string) $this->option('locale');
        $defaults = (string) $this->option('defaults');
        // V8: the installation template; a script without a terminal gets the camp, as before.
        $chosen = $this->option('template') ?: ($this->input->isInteractive()
            ? $this->choice('Template (camp: children\'s and youth camp; club: club without children)', Defaults::TEMPLATES, 0) : 'camp');
        $template = is_string($chosen) ? $chosen : 'camp';
        if (! in_array($template, Defaults::TEMPLATES, true)) {
            $this->error('The template is camp or club.');

            return self::FAILURE;
        }

        if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || $organisation === '' || $adminName === '') {
            $this->error('Organisation, administrator name and a valid e-mail address are required.');

            return self::FAILURE;
        }

        // N4: the disclaimer is shown before installing. Confirmed with the option or on the question; without either
        // (a script without a terminal) Kasmin is installed and an administrator confirms it on the system page.
        app()->setLocale(in_array($locale, ['de', 'en'], true) ? $locale : 'en');
        $this->newLine();
        $this->line('<comment>'.__('system.disclaimer.title').'</comment>');
        $this->line(Disclaimer::text());
        $this->newLine();
        $accepted = (bool) $this->option('accept-disclaimer');
        if (! $accepted && $this->input->isInteractive()) {
            if (! $this->confirm((string) __('system.disclaimer.accept'))) {
                $this->error('Not installed: the disclaimer was not accepted.');

                return self::FAILURE;
            }
            $accepted = true;
        }

        $installer->install($organisation, $locale, $defaults, $adminName, $adminEmail, $template);
        if ($accepted) {
            app(Disclaimer::class)->accept('cli', $adminName.' <'.mb_strtolower($adminEmail).'>');
        } else {
            $this->warn('The disclaimer is not confirmed yet: an administrator confirms it on the system page (Administration → System status).');
        }
        $this->info('Kasmin '.config('kasmin.version').' is installed.');

        return self::SUCCESS;
    }
}
