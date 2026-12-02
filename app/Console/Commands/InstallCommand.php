<?php

namespace App\Console\Commands;

use App\Support\Install\Defaults;
use App\Support\Install\Installer;
use App\Support\Install\InstallToken;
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
        {--accept-disclaimer : Confirm the disclaimer (shown before installing) without being asked}
        {--accounting= : Use the accounting: yes or no; asked if not given, yes without a terminal}
        {--budgets= : With the accounting, use budgets: yes or no; asked if not given, no without a terminal}
        {--cost-centers= : With the accounting, use cost centres: yes or no; asked if not given, no without a terminal}
        {--funds= : With the accounting, use funds (needs cost centres): yes or no; asked if not given, no without a terminal}';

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

        // 0.39 (Q3b): the accounting and, with it, budgets, cost centres and funds; all can be changed later in the settings.
        $accounting = $this->accounting();
        if (is_string($accounting)) {
            $this->error($accounting);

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

        $installer->install($organisation, $locale, $defaults, $adminName, $adminEmail, $template, $accounting);
        app(InstallToken::class)->forget(); // 0.47.1: as the web installer – the token of /install opens nothing any more
        if ($accepted) {
            app(Disclaimer::class)->accept('cli', $adminName.' <'.mb_strtolower($adminEmail).'>');
        } else {
            $this->warn('The disclaimer is not confirmed yet: an administrator confirms it on the system page (Administration → System status).');
        }
        $this->info('Kasmin '.config('kasmin.version').' is installed.');

        return self::SUCCESS;
    }

    /**
     * The answers about the accounting: from the options, else asked; a script without a terminal gets the defaults
     * (accounting on as before, budgets, cost centres and funds off). A text is the error.
     *
     * @return array<string, bool>|string
     */
    private function accounting(): array|string
    {
        $questions = [
            'accounting' => 'Use the accounting (periods, bookings, expense claims, reports)? No: Kasmin only invoices',
            'budgets' => 'Use budgets (a plan per period and cost centre, compared with what was booked)?',
            'cost_centers' => 'Use cost centres (what a booking was for, e.g. per event)?',
            'funds' => 'Use funds (results of projects kept over the years; needs cost centres)?',
        ];
        $answers = Installer::ACCOUNTING;
        foreach ($questions as $key => $question) {
            if ($key !== 'accounting' && ! $answers['accounting']) {
                break; // only with the accounting
            }
            $name = str_replace('_', '-', $key);
            $option = $this->option($name);
            if ($option === null && $key === 'funds' && ! $answers['cost_centers']) {
                break; // funds need cost centres: not asked without them
            }
            if ($option === null) {
                $answers[$key] = $this->input->isInteractive() ? (bool) $this->confirm($question, Installer::ACCOUNTING[$key]) : Installer::ACCOUNTING[$key];

                continue;
            }
            $value = filter_var($option, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($value === null) {
                return "--{$name} is yes or no.";
            }
            $answers[$key] = $value;
        }
        if ($answers['accounting'] && $answers['funds'] && ! $answers['cost_centers']) {
            return 'Funds need cost centres: use --cost-centers=yes with --funds=yes.';
        }

        return $answers;
    }
}
