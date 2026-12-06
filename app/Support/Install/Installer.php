<?php

namespace App\Support\Install;

use App\Models\Person;
use App\Models\Role;
use App\Support\LocalTime;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
    public function install(string $organisation, string $locale, string $defaults, string $adminName, string $adminEmail, string $template = 'camp', array $accounting = [], ?array $mail = null): Person
    {
        if (! $this->databaseAnswers()) {
            throw new RuntimeException((string) __('system.schema.text.unreachable'));
        }
        if ($this->isInstalled()) {
            throw new RuntimeException('Kasmin is already installed.');
        }
        if (! in_array($defaults, self::DEFAULTS, true) || ! in_array($locale, ['de', 'en'], true) || ! in_array($template, Defaults::TEMPLATES, true)) {
            throw new RuntimeException('Invalid language, defaults or template.');
        }
        $switches = self::accountingSwitches($accounting);

        // One language: the standard content comes in the language of the installation.
        $defaults = $defaults === 'none' ? 'none' : $locale;

        Artisan::call('migrate', ['--force' => true]);
        $this->guard->recordCodeVersion();

        foreach ([
            'organisation_name' => $organisation,
            'default_locale' => $locale,
            'installed_defaults' => $defaults,
            'installed_template' => $template,
            'timezone' => $locale === 'de' ? 'Europe/Vienna' : 'Europe/London', // can be changed in the settings
            'installed_at' => now()->toIso8601String(),
            ...$switches,
        ] as $key => $value) {
            DB::table('system_meta')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->defaults->install($defaults, $template);

        $email = Str::lower($adminEmail);
        [$first, $last] = array_pad(explode(' ', trim($adminName), 2), 2, '');
        $person = Person::query()->create(['first_name' => $first, 'last_name' => $last, 'locale' => $locale]);
        $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login', 'information'], 'is_primary' => true]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id'), 'starts_on' => LocalTime::today()->toDateString()]);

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
