<?php

namespace App\Support\Install;

use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\Logins;
use App\Support\Countries;
use App\Support\Finance\Currency;
use App\Support\Input\EmailAddress;
use App\Support\LocalTime;
use App\Support\Places\Places;
use App\Support\Places\PlaceUpdate;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\Schema\Tables;
use App\Support\Settings;
use App\Support\System\DatabaseEngine;
use App\Support\System\DatabaseServer;
use App\Support\System\Disclaimer;
use App\Support\System\PublicUrl;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Installs Kasmin into an empty database. Used by the web installer and by `php artisan kasmin:install`.
 *
 * @phpstan-import-type Smtp from InstallMail
 */
class Installer
{
    public function __construct(private readonly SchemaGuard $guard, private readonly Defaults $defaults) {}

    public function isInstalled(): bool
    {
        return $this->guard->status(fresh: true) !== SchemaStatus::NotInstalled;
    }

    /** Whether the database answers at all – one that does not is never installed into (it is no empty one). */
    public function databaseAnswers(): bool
    {
        return $this->guard->status(fresh: true) !== SchemaStatus::Unreachable;
    }

    /**
     * What the installers ask about the accounting and the answer when nothing is chosen: only whether it is used (on).
     * Budgets, cost centres and funds start off; they are switched on later in the settings, once somebody needs them.
     */
    public const ACCOUNTING = ['accounting' => true];

    /**
     * @param  string  $template  the content to begin with, in the language of the installation (Defaults::TEMPLATES)
     * @param  array<string, bool>  $accounting  "use accounting" (keys of ACCOUNTING; left out: its default)
     * @param  Smtp|DirectMail|null  $mail  how the installation sends its mails (InstallMail), stored as its mail account; null: none yet
     */
    public function install(string $organisation, string $locale, string $adminFirstName, string $adminLastName, string $adminEmail, string $template = 'camp', array $accounting = [], array|DirectMail|null $mail = null, ?string $country = null, ?string $currency = null): Person
    {
        if (! $this->databaseAnswers()) {
            throw new RuntimeException((string) __('system.schema.text.unreachable'));
        }
        if ($this->isInstalled()) {
            throw new RuntimeException('Kasmin is already installed.');
        }
        self::validate($locale, $template, $accounting);
        $this->migrate();

        return $this->setUp($organisation, $locale, $adminFirstName, $adminLastName, $adminEmail, $template, $accounting, $mail, $country, $currency);
    }

    /**
     * The answers that install() takes.
     *
     * @param  array<string, bool>  $accounting
     *
     * @throws RuntimeException
     */
    public static function validate(string $locale, string $template, array $accounting = []): void
    {
        if (! in_array($locale, ['de', 'en'], true) || ! in_array($template, Defaults::TEMPLATES, true)) {
            throw new RuntimeException('Invalid language or template.');
        }
        self::accountingSwitches($accounting);
    }

    /** Every migration at once (kasmin:install, a container, the CI); the web installer runs them in stages (StagedInstallation). */
    public function migrate(): void
    {
        Artisan::call('migrate', ['--force' => true]);
    }

    /**
     * What install() does after the migrations – the settings, the roles and the standard content, the first person with
     * administration rights and the mail server. One part of the web installer in stages, there in one transaction.
     *
     * @param  array<string, bool>  $accounting
     * @param  Smtp|DirectMail|null  $mail
     * @param  bool  $addressProved  the address of the first administrator needs no confirmation any more
     */
    public function setUp(string $organisation, string $locale, string $adminFirstName, string $adminLastName, string $adminEmail, string $template = 'camp', array $accounting = [], array|DirectMail|null $mail = null, ?string $country = null, ?string $currency = null, bool $addressProved = false): Person
    {
        self::validate($locale, $template, $accounting);
        $switches = self::accountingSwitches($accounting);

        $this->guard->recordCodeVersion();
        $zone = $locale === 'de' ? 'Europe/Vienna' : 'Europe/London'; // can be changed in the settings

        foreach ([
            'organisation_name' => $organisation,
            'default_locale' => $locale,
            'installed_template' => $template,
            'timezone' => $zone,
            'installed_at' => now()->toIso8601String(),
            // The country of the organisation says which currency it uses, unless another one was chosen.
            'organisation_country' => (string) Countries::normalise($country),
            Currency::SETTING => $currency ?? Currency::ofCountry(Countries::normalise($country)),
            ...$switches,
        ] as $key => $value) {
            DB::table('system_meta')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        config(['kasmin.timezone' => $zone]); // "today" is from here on the day of the installation, not the one of UTC
        $this->defaults->install($locale, $template); // one language: the standard content comes in the one of the installation

        $email = EmailAddress::normalise($adminEmail);
        $person = Person::query()->create(['first_name' => trim($adminFirstName), 'last_name' => trim($adminLastName), 'email' => $email]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id'), 'starts_on' => LocalTime::today()->toDateString()]);

        if ($addressProved) {
            Logins::confirmAddress($person, $email, 'installation');
        }

        // So that the mails with login links reach the first administrator.
        if ($mail !== null) {
            app(InstallMail::class)->store($mail);
        }

        // In a container: the remaining environment variables, once.
        if (config('kasmin.runtime') === 'docker') {
            app(EnvConfig::class)->store($email);
        }

        // The person is the login (0.34): it logs in with one-time links and codes to this address.
        return $person;
    }

    /**
     * An installation from start to end – the one service of the web installer, `kasmin:install` and the start of a
     * container (they only collect the answers): requirements and database server, the prefix of the tables (tables of other
     * applications are left alone, one in the way stops it before anything happens), the installation itself, the public
     * address, the disclaimer, and what is no longer needed afterwards (the one-time token, the lines of the set-up script in
     * .env). The messages say what to do; nothing is installed then.
     *
     * @throws InstallationRefused
     */
    public function complete(InstallationRequest $request): Person
    {
        $this->prepare($request);
        $person = $this->install($request->organisation, $request->locale, $request->adminFirstName, $request->adminLastName, $request->adminEmail, $request->template, $request->accounting, $request->mail, $request->country, $request->currency);
        $this->conclude($request);

        return $person;
    }

    /**
     * What complete() checks before anything is created – also the web installer in stages, before its first stage:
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
        // Without InnoDB nothing is installed; 0.46.2: MariaDB/MySQL as new as requirements.json says (one check).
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
            self::validate($request->locale, $request->template, $request->accounting);
        } catch (RuntimeException $e) {
            throw new InstallationRefused('defaults', $e->getMessage());
        }
        // In a container the variables are stored during the installation: a wrong one would stop it half way.
        if (config('kasmin.runtime') === 'docker' && ($problems = EnvConfig::problems()) !== []) {
            throw new InstallationRefused('environment', implode(' ', $problems));
        }
        // Tables of other applications are left alone; a table that Kasmin is about to create stops the installation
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
     * What complete() does after the installation – the public address, the disclaimer, the lists of postal codes, and what is no longer needed
     * (the one-time token, the lines of the set-up script in .env); the mark of the configuration.
     */
    public function conclude(InstallationRequest $request): void
    {
        if ($request->publicUrl !== null) {
            PublicUrl::confirm($request->publicUrl);
        }
        if ($request->disclaimer !== null) {
            app(Disclaimer::class)->accept($request->disclaimer, $request->adminFirstName.' '.$request->adminLastName.' <'.EmailAddress::normalise($request->adminEmail).'>');
        }
        Settings::set(Places::SETTING, $request->placeDirectory ? '1' : '0');
        app(InstallToken::class)->forget(); // the token of /install opens nothing any more
        InstallDkimKey::forget(); // in the database now, when it is used
        InstallSessionHandler::forgetOthers(session()->isStarted() ? session()->getId() : null);
        InstallMail::forgetEnv(); // the data of the set-up script are in the database now
        ConfiguredMarker::ensure('installation'); // The set-up script opens nothing any more, also without .env
        // Last, when the page has its answer and nothing is left to do: a slow source, or a hoster that stops the request, spoils nothing.
        // The current lists of postal codes and places; what cannot be loaded now comes with the cron job.
        app()->terminating(PlaceUpdate::install(...));
    }

    /**
     * The settings of the answers about the accounting.
     *
     * @param  array<string, bool>  $chosen
     * @return array<string, string>
     *
     * @throws RuntimeException for an unknown answer
     */
    public static function accountingSwitches(array $chosen): array
    {
        if (($unknown = array_diff(array_keys($chosen), array_keys(self::ACCOUNTING))) !== []) {
            throw new RuntimeException('Unknown answer about the accounting: '.implode(', ', $unknown).'.');
        }

        return ['use_accounting' => array_merge(self::ACCOUNTING, $chosen)['accounting'] ? '1' : '0'];
    }
}
