<?php

namespace App\Support\Install;

use App\Models\Person;
use App\Models\Role;
use App\Support\Countries;
use App\Support\Finance\Currency;
use App\Support\Input\EmailAddress;
use App\Support\LocalTime;
use App\Support\People\PersonFields;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\Schema\Tables;
use App\Support\System\CronCommands;
use App\Support\System\DatabaseEngine;
use App\Support\System\DatabaseServer;
use App\Support\System\Disclaimer;
use App\Support\System\PublicUrl;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Installs Kasmin into an empty database. Used by the web installer and by `php artisan kasmin:install`.
 */
class Installer
{
    public const DEFAULTS = ['de', 'en', 'none'];

    public function __construct(private readonly SchemaGuard $guard, private readonly Defaults $defaults) {}

    public function isInstalled(): bool
    {
        return $this->guard->status(fresh: true) !== SchemaStatus::NotInstalled;
    }

    /** 26B: whether the database answers at all – one that does not is never installed into (it is no empty one). */
    public function databaseAnswers(): bool
    {
        return $this->guard->status(fresh: true) !== SchemaStatus::Unreachable;
    }

    /**
     * What the installers ask about the accounting (0.39, Q3b) and their answers when nothing is chosen: the accounting
     * on (as before), budgets, cost centres and funds off. Everything can be changed later in the settings.
     */
    public const ACCOUNTING = ['accounting' => true, 'budgets' => false, 'cost_centers' => false, 'funds' => false];

    /**
     * @param  string  $defaults  'none' for no standard content (forms, templates, automations …); anything else installs
     *                            it in the language of the installation
     * @param  string  $template  'camp' (children's and youth camp) or 'club' (club without children), see Defaults
     * @param  array<string, bool>  $accounting  "use accounting" and, only with it, "use budgets", "use cost centres" and
     *                                           "use funds" (keys of ACCOUNTING; what is left out has its default)
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}|null  $mail  the mail server the installer tested (InstallMail), stored as the mail account of the installation; null: none yet (02b)
     */
    public function install(string $organisation, string $locale, string $defaults, string $adminName, string $adminEmail, string $template = 'camp', array $accounting = [], ?array $mail = null, ?string $country = null, ?string $currency = null): Person
    {
        if (! $this->databaseAnswers()) {
            throw new RuntimeException((string) __('system.schema.text.unreachable'));
        }
        if ($this->isInstalled()) {
            throw new RuntimeException('Kasmin is already installed.');
        }
        self::validate($locale, $defaults, $template, $accounting);
        $this->migrate();

        return $this->setUp($organisation, $locale, $defaults, $adminName, $adminEmail, $template, $accounting, $mail, $country, $currency);
    }

    /**
     * The answers that install() takes.
     *
     * @param  array<string, bool>  $accounting
     *
     * @throws RuntimeException
     */
    public static function validate(string $locale, string $defaults, string $template, array $accounting = []): void
    {
        if (! in_array($defaults, self::DEFAULTS, true) || ! in_array($locale, ['de', 'en'], true) || ! in_array($template, Defaults::TEMPLATES, true)) {
            throw new RuntimeException('Invalid language, defaults or template.');
        }
        self::accountingSwitches($accounting);
    }

    /** Every migration at once (kasmin:install, a container, the CI); the web installer runs them in stages (StagedInstallation). */
    public function migrate(): void
    {
        Artisan::call('migrate', ['--force' => true]);
    }

    /**
     * N10 (22): what install() does after the migrations – the settings, the roles and the standard content, the first person with
     * administration rights and the mail server. One part of the web installer in stages, there in one transaction.
     *
     * @param  array<string, bool>  $accounting
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}|null  $mail
     */
    public function setUp(string $organisation, string $locale, string $defaults, string $adminName, string $adminEmail, string $template = 'camp', array $accounting = [], ?array $mail = null, ?string $country = null, ?string $currency = null): Person
    {
        self::validate($locale, $defaults, $template, $accounting);
        $switches = self::accountingSwitches($accounting);

        // One language: the standard content comes in the language of the installation.
        $defaults = $defaults === 'none' ? 'none' : $locale;

        $this->guard->recordCodeVersion();
        $zone = $locale === 'de' ? 'Europe/Vienna' : 'Europe/London'; // can be changed in the settings

        foreach ([
            'organisation_name' => $organisation,
            'default_locale' => $locale,
            'installed_defaults' => $defaults,
            'installed_template' => $template,
            'timezone' => $zone,
            'installed_at' => now()->toIso8601String(),
            // N11 (F37): the country of the organisation says which currency it uses, unless another one was chosen.
            'organisation_country' => (string) Countries::normalise($country),
            Currency::SETTING => $currency ?? Currency::ofCountry(Countries::normalise($country)),
            ...$switches,
        ] as $key => $value) {
            DB::table('system_meta')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        config(['kasmin.timezone' => $zone]); // "today" is from here on the day of the installation, not the one of UTC
        $this->defaults->install($defaults, $template);

        $email = EmailAddress::normalise($adminEmail);
        [$first, $last] = array_pad(explode(' ', trim($adminName), 2), 2, '');
        $person = Person::query()->create(['first_name' => $first, 'last_name' => $last, 'email' => $email]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id'), 'starts_on' => LocalTime::today()->toDateString()]);
        app(PersonFields::class)->joinsToday($person);

        // 02b: the mail server, so that the mail with the login link reaches the first administrator.
        if ($mail !== null) {
            app(InstallMail::class)->store($mail);
        }

        // In a container: the remaining environment variables, once (DK02).
        if (config('kasmin.runtime') === 'docker') {
            app(EnvConfig::class)->store($email);
        }

        // The person is the login (0.34): it logs in with one-time links and codes to this address.
        return $person;
    }

    /**
     * N2 (B): an installation from start to end – the one service of the web installer, `kasmin:install` and the start of a
     * container (they only collect the answers): requirements and database server, the prefix of the tables (tables of other
     * applications are left alone, one in the way stops it before anything happens), the installation itself, the public
     * address, the disclaimer, and what is no longer needed afterwards (the one-time token, the lines of the set-up script in
     * .env). On web hosting also the token of the web cron (CronCommands). The messages say what to do; nothing is installed then.
     *
     * @throws InstallationRefused
     */
    public function complete(InstallationRequest $request): Person
    {
        $this->prepare($request);
        $person = $this->install($request->organisation, $request->locale, $request->defaults, $request->adminName, $request->adminEmail, $request->template, $request->accounting, $request->mail, $request->country, $request->currency);
        $this->conclude($request);

        return $person;
    }

    /**
     * N10 (22): what complete() checks before anything is created – also the web installer in stages, before its first stage:
     * the requirements, the database server, the tables in the way and the prefix of the tables (written to .env).
     *
     * @throws InstallationRefused
     */
    public function prepare(InstallationRequest $request): void
    {
        if (! $this->databaseAnswers()) {
            throw new InstallationRefused('database', (string) __('system.schema.text.unreachable'));
        }
        if ($this->isInstalled()) {
            throw new InstallationRefused('installed', 'Kasmin is already installed. Use kasmin:upgrade for upgrades.');
        }
        // R26: without InnoDB nothing is installed; 0.46.2: MariaDB/MySQL as new as requirements.json says (N2: one check).
        if (app(DatabaseEngine::class)->innoDbAvailable() === false) {
            throw new InstallationRefused('database', (string) __('install.innodb_missing'));
        }
        if (($server = app(DatabaseServer::class)->detect()) !== null && ! DatabaseServer::isSupported($server)) {
            throw new InstallationRefused('database', (string) __('install.database_too_old', ['server' => $server['kind'].' '.$server['version'],
                'mariadb' => DatabaseServer::minimum('MariaDB'), 'mysql' => DatabaseServer::minimum('MySQL')]));
        }
        if (! app(Requirements::class)->passes()) {
            throw new InstallationRefused('requirements', (string) __('install.requirements_failed'));
        }
        try {
            self::validate($request->locale, $request->defaults, $request->template, $request->accounting);
        } catch (RuntimeException $e) {
            throw new InstallationRefused('defaults', $e->getMessage());
        }
        // 96A/83A: tables of other applications are left alone; a table that Kasmin is about to create stops the installation
        // half way – said before anything happens, with the way out.
        $prefix = $request->prefix ?? Tables::prefix();
        if (($conflicting = Tables::conflicting($prefix)) !== []) {
            throw new InstallationRefused('database', (string) __('install.tables.conflicting', [
                'count' => count($conflicting), 'tables' => implode(', ', array_slice($conflicting, 0, 15)).(count($conflicting) > 15 ? ', …' : ''),
                'prefix' => $prefix === '' ? __('install.prefix.none') : $prefix,
            ]));
        }
        if ($prefix !== Tables::prefix()) {
            try {
                TablePrefix::choose($prefix); // written to .env before the first table is created
            } catch (RuntimeException $e) {
                throw new InstallationRefused('database', $e->getMessage());
            }
        }
    }

    /**
     * N10 (22): what complete() does after the installation – the public address, the disclaimer, and what is no longer needed
     * (the one-time token, the lines of the set-up script in .env); the token of the web cron and the mark of the configuration.
     */
    public function conclude(InstallationRequest $request): void
    {
        if ($request->publicUrl !== null) {
            PublicUrl::confirm($request->publicUrl);
        }
        if ($request->disclaimer !== null) {
            app(Disclaimer::class)->accept($request->disclaimer, $request->adminName.' <'.EmailAddress::normalise($request->adminEmail).'>');
        }
        app(InstallToken::class)->forget(); // the token of /install opens nothing any more
        InstallMail::forgetEnv(); // the data of the set-up script are in the database now
        CronCommands::ensureToken(); // N2: the address of the web cron is ready on the last page
        ConfiguredMarker::ensure('installation'); // N7 (211B): the set-up script opens nothing any more, also without .env
    }

    /**
     * The settings of the answers about the accounting: without the accounting the other switches are off (they are only
     * shown with it); funds need cost centres.
     *
     * @param  array<string, bool>  $chosen
     * @return array<string, string>
     *
     * @throws RuntimeException for an unknown answer or funds without cost centres
     */
    public static function accountingSwitches(array $chosen): array
    {
        if (($unknown = array_diff(array_keys($chosen), array_keys(self::ACCOUNTING))) !== []) {
            throw new RuntimeException('Unknown answer about the accounting: '.implode(', ', $unknown).'.');
        }
        $answers = array_merge(self::ACCOUNTING, $chosen);
        $used = $answers['accounting'];
        if ($used && $answers['funds'] && ! $answers['cost_centers']) {
            throw new RuntimeException((string) __('accounting.switch.cost_centers_first'));
        }
        $on = fn (string $key) => $used && $answers[$key] ? '1' : '0';

        return ['use_accounting' => $used ? '1' : '0', 'use_budgets' => $on('budgets'), 'use_cost_centers' => $on('cost_centers'), 'use_funds' => $on('funds')];
    }
}
