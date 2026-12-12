<?php

namespace App\Http\Controllers;

use App\Support\Input\EmailAddress;
use App\Support\Install\Defaults;
use App\Support\Install\EnvConfig;
use App\Support\Install\InstallationRefused;
use App\Support\Install\InstallationRequest;
use App\Support\Install\Installer;
use App\Support\Install\InstallMail;
use App\Support\Install\InstallToken;
use App\Support\Install\MailSuggestions;
use App\Support\Install\Requirements;
use App\Support\Install\TablePrefix;
use App\Support\Mail\MailEncryption;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Schema\Tables;
use App\Support\System\DatabaseEngine;
use App\Support\System\DatabaseServer;
use App\Support\System\PublicUrl;
use App\Support\System\SetupFunctions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

/**
 * Web installer. Only reachable while the database is empty, and only with the one-time token (0.46.2, InstallToken):
 * /install?token=… keeps it in the session for the form.
 *
 * N2: a wizard in steps that goes on where the set-up script (steps 1–3: requirements, database, version) ended – 4 organisation,
 * 5 mail server, 6 first person with administration rights, 7 standard content and accounting. Each step is checked when it is
 * left; forward only after a valid step, back at any time, a step whose steps before are not done cannot be opened. The answers
 * are kept in the session (the password of the mail server encrypted) until step 7 installs with all of them – through
 * Installer::complete(), like kasmin:install and the start of a container. A form with every field at once (no "step") installs
 * directly, as before (scripts, the CI).
 */
class InstallController extends Controller
{
    /** The steps of this part of the wizard. */
    public const array STEPS = [4, 5, 6, 7];

    private const string WIZARD = 'install_wizard';

    public function __construct(private readonly Installer $installer, private readonly Requirements $requirements) {}

    public function show(Request $request): View|RedirectResponse|Response
    {
        if ($this->installer->isInstalled()) {
            return redirect('/');
        }
        $wizard = $this->wizard($request);
        $lang = $request->query('lang', $wizard['data']['locale'] ?? EnvConfig::value('KASMIN_LOCALE')); // a container may give the language
        app()->setLocale($lang === 'en' ? 'en' : 'de');
        if ($request->filled('token')) {
            $request->session()->put(InstallToken::SESSION_KEY, self::text($request->query('token')));
        }
        if (! $this->tokenValid($request)) {
            return $this->tokenNeeded($request);
        }
        $step = self::currentStep($request->integer('step') > 0 ? $request->integer('step') : null, $wizard['done']);
        $data = $wizard['data'];
        $publicUrl = self::text($data['public_url'] ?? EnvConfig::value('KASMIN_PUBLIC_URL') ?? PublicUrl::fromRequest($request));
        $given = EnvConfig::form() + InstallMail::given(); // a container (0.39) or the set-up script (02b) fill the form
        $own = array_values(array_filter([self::text($request->server('SERVER_ADDR')), self::text($request->server('LOCAL_ADDR'))], fn (string $a) => $a !== ''));
        $server = app(DatabaseServer::class)->detect();

        return view('install.show', [
            'step' => $step,
            'done' => $wizard['done'],
            'data' => $data,
            'given' => $given,
            'stepBar' => self::stepBar($step, $wizard['done']),
            'checks' => $this->requirements->check(),
            'passes' => $this->requirements->passes(),
            'server' => $server,
            'innodb' => app(DatabaseEngine::class)->innoDbAvailable() !== false,
            'databaseTooOld' => $server !== null && ! DatabaseServer::isSupported($server) ? $this->databaseTooOld() : null,
            // 02e: the public address – the variable of a container, else the address this page was opened with.
            'publicUrl' => $publicUrl,
            'publicUrlGiven' => isset($data['public_url']) || EnvConfig::value('KASMIN_PUBLIC_URL') !== null,
            // N2: the mail server – given already (only shown), proposals for the server, the sender, the warning.
            'mailGiven' => isset($given['smtp_host']) && ! $request->boolean('change_mail'),
            'mailHosts' => $step === 5 ? MailSuggestions::hosts($publicUrl) : [],
            'ownHosts' => $step === 5 ? MailSuggestions::ownHosts($publicUrl, $own) : [],
            'senderAddress' => MailSuggestions::senderAddress($publicUrl),
            'senderName' => MailSuggestions::senderName(self::text($data['organisation'] ?? $given['organisation'] ?? '')),
            // N2: the disclaimer was confirmed in step 1 of the set-up script (KASMIN_DISCLAIMER_ACCEPTED in .env).
            'disclaimerDone' => EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null,
            // 96A: the prefix of the tables – proposed (kasmin_) where nobody set it, else shown; 83A: what the database holds.
            'prefixChoosable' => TablePrefix::choosable(),
            'prefix' => $prefix = TablePrefix::proposed(),
            'prefixUsed' => TablePrefix::usesPrefix(),
            'tables' => Tables::beforeInstallation($prefix),
        ]);
    }

    public function store(Request $request): View|RedirectResponse|Response
    {
        if ($this->installer->isInstalled()) {
            return redirect('/');
        }
        $wizard = $this->wizard($request);
        app()->setLocale(($request->input('locale') ?? $wizard['data']['locale'] ?? 'de') === 'en' ? 'en' : 'de'); // messages in the chosen language
        if (! $this->tokenValid($request)) {
            return $this->tokenNeeded($request);
        }
        if (! $request->has('step')) {
            return $this->installAtOnce($request);
        }
        $step = $request->integer('step');
        if (! self::allowed($step, $wizard['done'])) {
            return redirect('/install?step='.self::currentStep(null, $wizard['done']));
        }
        if ($request->input('action') === 'back') {
            return redirect('/install?step='.max(4, $step - 1));
        }
        $data = match ($step) {
            4 => $request->validate([
                'locale' => ['required', 'in:de,en'],
                'organisation' => ['required', 'string', 'max:200'],
                // 02e: the public address the form shows for confirmation.
                'public_url' => ['required', 'string', 'max:200', function (string $attribute, mixed $value, \Closure $fail) {
                    if (($problem = PublicUrl::problem(self::text($value))) !== null) {
                        $fail($problem);
                    }
                }],
            ]),
            5 => $this->mailStep($request, $wizard),
            6 => $request->validate(['admin_name' => ['required', 'string', 'max:200'], 'admin_email' => ['required', 'email', 'max:254']]),
            default => $this->contentStep($request),
        };
        if ($data instanceof RedirectResponse) {
            return $data;
        }
        /** @var array<string, mixed> $data */
        $wizard['data'] = array_merge($wizard['data'], $data);
        $wizard['done'] = array_values(array_unique([...$wizard['done'], $step]));
        $request->session()->put(self::WIZARD, $wizard);
        if ($step < 7) {
            return redirect('/install?step='.($step + 1));
        }

        return $this->finish($request, $wizard['data']);
    }

    /**
     * Step 5: the mail server. "Check and continue" logs in to the server (and sends a test mail to the address of the field
     * "send a test mail to"); a failed check comes back with the answer of the server (without the password) and can be skipped
     * knowingly. A mail server given by the set-up script or a container is only shown ("take it like this" or "change").
     *
     * @param  array{done: list<int>, data: array<string, mixed>}  $wizard
     * @return array<string, mixed>|RedirectResponse
     */
    private function mailStep(Request $request, array $wizard): array|RedirectResponse
    {
        $organisation = self::text($wizard['data']['organisation'] ?? '');
        if ($request->input('mail') === 'given') {
            $given = InstallMail::given();
            if (! isset($given['smtp_host'])) {
                return back();
            }

            return ['mail' => 'smtp', 'smtp' => self::sealed(InstallMail::settings($given, $organisation)), 'mail_test' => 'given'];
        }
        /** @var array<string, mixed> $data */
        $data = $request->validate(InstallMail::rules(), ['smtp_host.regex' => __('install.mail.host_invalid')]);
        if (($data['mail'] ?? 'later') !== 'smtp') {
            return ['mail' => 'later', 'smtp' => null, 'mail_test' => 'none'];
        }
        $smtp = InstallMail::settings($data, $organisation);
        $test = $request->boolean('mail_skip_test') ? 'skipped' : 'passed';
        $to = self::text($data['mail_test_to'] ?? '') !== '' ? EmailAddress::normalise(self::text($data['mail_test_to'])) : null;
        if ($test === 'passed') {
            try {
                if ($to !== null) {
                    app(InstallMail::class)->test($smtp, $to, app()->getLocale());
                } else {
                    app(InstallMail::class)->login($smtp);
                }
            } catch (SmtpCheckFailed $e) {
                return back()->withInput($request->except('smtp_password'))->withErrors(['mail' => InstallMail::failure($e, $to ?? '–')]);
            }
        }

        return ['mail' => 'smtp', 'smtp' => self::sealed($smtp), 'mail_test' => $test, 'mail_test_to' => $to];
    }

    /**
     * Step 7: the template (with or without children), the standard content, the accounting (N2: "No, invoices only" is the
     * answer to begin with; budgets, cost centres and funds only with "Yes"), the prefix of the tables and – where the set-up
     * script did not ask – the disclaimer.
     *
     * @return array<string, mixed>
     */
    private function contentStep(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'template' => ['required', 'in:'.implode(',', Defaults::TEMPLATES)],
            'defaults' => ['required', 'in:yes,none'],
            'accounting' => ['required', 'in:yes,no'],
            ...self::accountingRules($request),
            'disclaimer' => [EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null ? 'nullable' : 'accepted'],
        ], ['disclaimer.accepted' => __('install.disclaimer_required')]);

        return $data + ['has_db_prefix' => $request->exists('db_prefix')];
    }

    /**
     * Installs with the answers of all steps (Installer::complete()) and shows the last page: the version, the mail server and
     * the commands of the cron job.
     *
     * @param  array<string, mixed>  $data
     */
    private function finish(Request $request, array $data): View|RedirectResponse
    {
        $smtp = self::unsealed($data['smtp'] ?? null);
        $prefix = ! TablePrefix::choosable() ? null : (($data['has_db_prefix'] ?? false) === true ? trim(self::text($data['db_prefix'] ?? '')) : Tables::PROPOSED_PREFIX);
        try {
            $this->installer->complete(new InstallationRequest(
                organisation: self::text($data['organisation'] ?? null), locale: self::text($data['locale'] ?? null), defaults: $data['defaults'] === 'none' ? 'none' : self::text($data['locale'] ?? null),
                adminName: self::text($data['admin_name'] ?? null), adminEmail: self::text($data['admin_email'] ?? null), template: self::text($data['template'] ?? null),
                accounting: self::accounting($data), mail: $smtp, publicUrl: self::text($data['public_url'] ?? null), prefix: $prefix,
                disclaimer: EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null ? 'setup' : 'web',
            ));
        } catch (InstallationRefused $e) {
            return redirect('/install?step=7')->withErrors([$e->topic => $e->getMessage()]);
        }
        $request->session()->forget([self::WIZARD, InstallToken::SESSION_KEY]);

        return view('install.done', ['version' => config('kasmin.version'), 'mailTest' => $smtp === null ? 'none' : self::text($data['mail_test'] ?? 'passed'),
            'mailTestTo' => $data['mail_test_to'] ?? null, 'adminEmail' => EmailAddress::normalise(self::text($data['admin_email'] ?? null))]);
    }

    /**
     * Every field at once (no step): validated and installed in one request, as before N2 – for scripts and the CI. The mail
     * server is tested with a test mail to the first administrator.
     */
    private function installAtOnce(Request $request): View|RedirectResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'locale' => ['required', 'in:de,en'],
            'defaults' => ['required', 'in:yes,de,en,none'],
            'template' => ['nullable', 'in:'.implode(',', Defaults::TEMPLATES)],
            'organisation' => ['required', 'string', 'max:200'],
            'admin_name' => ['required', 'string', 'max:200'],
            'admin_email' => ['required', 'email', 'max:254'],
            'public_url' => ['nullable', 'string', 'max:200', function (string $attribute, mixed $value, \Closure $fail) {
                if (($problem = PublicUrl::problem(self::text($value))) !== null) {
                    $fail($problem);
                }
            }],
            // 0.39 (Q3b): left out, the accounting as before (the steps of the page start with "No, invoices only").
            'accounting' => ['sometimes', 'in:yes,no'],
            ...self::accountingRules($request),
            'disclaimer' => [EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null ? 'nullable' : 'accepted'],
            ...InstallMail::rules(),
        ], ['disclaimer.accepted' => __('install.disclaimer_required'), 'smtp_host.regex' => __('install.mail.host_invalid')]);
        app()->setLocale(self::text($data['locale']));
        $mail = null;
        $test = 'none';
        if (($data['mail'] ?? 'later') === 'smtp') {
            $mail = InstallMail::settings($data, self::text($data['organisation']));
            $test = $request->boolean('mail_skip_test') ? 'skipped' : 'passed';
            if ($test === 'passed') {
                try {
                    app(InstallMail::class)->test($mail, EmailAddress::normalise(self::text($data['admin_email'])), self::text($data['locale']));
                } catch (SmtpCheckFailed $e) {
                    return back()->withInput($request->except('smtp_password'))->withErrors(['mail' => InstallMail::failure($e, EmailAddress::normalise(self::text($data['admin_email'])))]);
                }
            }
        }
        $prefix = ! TablePrefix::choosable() ? null : ($request->exists('db_prefix') ? $request->string('db_prefix')->trim()->toString() : Tables::PROPOSED_PREFIX);
        try {
            $this->installer->complete(new InstallationRequest(
                organisation: self::text($data['organisation']), locale: self::text($data['locale']), defaults: $data['defaults'] === 'none' ? 'none' : self::text($data['locale']),
                adminName: self::text($data['admin_name']), adminEmail: self::text($data['admin_email']), template: self::text($data['template'] ?? 'camp'),
                accounting: self::accounting(['accounting' => $data['accounting'] ?? 'yes', 'budgets' => $request->boolean('budgets'), 'cost_centers' => $request->boolean('cost_centers'), 'funds' => $request->boolean('funds')]),
                mail: $mail, publicUrl: self::text($data['public_url'] ?? PublicUrl::fromRequest($request)), prefix: $prefix,
                disclaimer: EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null ? 'setup' : 'web',
            ));
        } catch (InstallationRefused $e) {
            return back()->withInput($request->except('smtp_password'))->withErrors([$e->topic => $e->getMessage()]);
        }
        $request->session()->forget([self::WIZARD, InstallToken::SESSION_KEY]);

        return view('install.done', ['version' => config('kasmin.version'), 'mailTest' => $test, 'mailTestTo' => null, 'adminEmail' => EmailAddress::normalise(self::text($data['admin_email']))]);
    }

    /**
     * 02f: the set-up script sends the one-time token here in a POST request (and so does the form of the token page): it is kept
     * in the session and /install opens without it in the address – so it is neither in the access log of the web server nor in
     * the history of the browser or a Referer. A wrong token shows the token page (403).
     */
    public function handover(Request $request): RedirectResponse|Response
    {
        if ($this->installer->isInstalled()) {
            return redirect('/');
        }
        $lang = $request->input('lang') === 'en' ? 'en' : 'de';
        app()->setLocale($lang);
        $token = trim(self::text($request->input('token')));
        if (! app(InstallToken::class)->valid($token)) {
            return $this->tokenNeeded($request);
        }
        $request->session()->regenerate();
        $request->session()->put(InstallToken::SESSION_KEY, $token);
        $request->session()->forget(self::WIZARD);

        return redirect('/install?lang='.$lang, 303);
    }

    /**
     * At most 15 names of tables, for a message.
     *
     * @param  list<string>  $tables
     */
    public static function names(array $tables): string
    {
        return implode(', ', array_slice($tables, 0, 15)).(count($tables) > 15 ? ', …' : '');
    }

    /**
     * Whether a step may be opened: it is one of this part, and every step before it (from 4 on) is done.
     *
     * @param  list<int>  $done
     */
    public static function allowed(int $step, array $done): bool
    {
        foreach (self::STEPS as $before) {
            if ($before < $step && ! in_array($before, $done, true)) {
                return false;
            }
        }

        return in_array($step, self::STEPS, true);
    }

    /**
     * The step to show: the one asked for when it may be opened, else the first that is not done.
     *
     * @param  list<int>  $done
     */
    public static function currentStep(?int $wanted, array $done): int
    {
        if ($wanted !== null && self::allowed($wanted, $done)) {
            return $wanted;
        }
        foreach (self::STEPS as $step) {
            if (! in_array($step, $done, true)) {
                return $step;
            }
        }

        return 7;
    }

    /**
     * The bar of all seven steps (N2: the one of the set-up script, ks_step_bar()): 1–3 are done in the set-up script and cannot
     * be opened from here; of 4–7 the ones whose steps before are done are links.
     *
     * @param  list<int>  $done
     */
    public static function stepBar(int $current, array $done): string
    {
        SetupFunctions::load();
        $links = array_values(array_filter(self::STEPS, fn (int $s) => self::allowed($s, $done)));

        return \ks_step_bar($current, [1, 2, 3, ...$done], app()->getLocale(), false, $links, url('/install').'?step=');
    }

    /** @return array<string, list<mixed>> budgets, cost centres, funds and the prefix of the tables */
    private static function accountingRules(Request $request): array
    {
        return [
            'budgets' => ['sometimes', 'boolean'], 'cost_centers' => ['sometimes', 'boolean'],
            'funds' => ['sometimes', 'boolean', function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                if ($request->boolean('funds') && $request->input('accounting') === 'yes' && ! $request->boolean('cost_centers')) {
                    $fail(__('install.funds_need_cost_centers'));
                }
            }],
            // 96A: the prefix of the tables, where the installer may choose it (TablePrefix::choosable()).
            'db_prefix' => ['nullable', 'string', 'max:'.Tables::MAX_PREFIX, function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || ! Tables::validPrefix($value)) {
                    $fail(__('install.prefix.invalid', ['max' => Tables::MAX_PREFIX]));
                }
            }],
        ];
    }

    /**
     * The answers about the accounting (0.39, Q3b): without the accounting the parts are off.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, bool>
     */
    private static function accounting(array $data): array
    {
        $used = ($data['accounting'] ?? 'no') === 'yes';
        $part = fn (string $key): bool => $used && filter_var($data[$key] ?? false, FILTER_VALIDATE_BOOLEAN);

        return ['accounting' => $used, 'budgets' => $part('budgets'), 'cost_centers' => $part('cost_centers'), 'funds' => $part('funds')];
    }

    /**
     * The mail server in the session: the password encrypted with the key of the installation.
     *
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp
     * @return array<string, mixed>
     */
    private static function sealed(array $smtp): array
    {
        return ['password' => $smtp['password'] === null ? null : Crypt::encryptString($smtp['password'])] + $smtp;
    }

    /** @return array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}|null */
    private static function unsealed(mixed $smtp): ?array
    {
        if (! is_array($smtp)) {
            return null;
        }

        return ['host' => self::text($smtp['host'] ?? null), 'port' => is_numeric($smtp['port'] ?? null) ? (int) $smtp['port'] : 25, 'encryption' => MailEncryption::normal($smtp['encryption'] ?? 'ssl'),
            'username' => is_string($smtp['username'] ?? null) ? $smtp['username'] : null,
            'password' => is_string($smtp['password'] ?? null) ? Crypt::decryptString($smtp['password']) : null, 'from_address' => self::text($smtp['from_address'] ?? null),
            'from_name' => is_string($smtp['from_name'] ?? null) ? $smtp['from_name'] : null];
    }

    /** @return array{done: list<int>, data: array<string, mixed>} */
    private function wizard(Request $request): array
    {
        $wizard = $request->session()->get(self::WIZARD);
        if (! is_array($wizard)) {
            return ['done' => [], 'data' => []];
        }

        $data = [];
        foreach ((array) ($wizard['data'] ?? []) as $key => $value) {
            $data[(string) $key] = $value;
        }

        return ['done' => array_values(array_filter((array) ($wizard['done'] ?? []), is_int(...))), 'data' => $data];
    }

    /** A value of the form or the session as text (an array or an object is no text). */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function databaseTooOld(): string
    {
        $server = app(DatabaseServer::class)->detect();

        return (string) __('install.database_too_old', ['server' => $server === null ? '?' : $server['kind'].' '.$server['version'], 'mariadb' => DatabaseServer::minimum('MariaDB'), 'mysql' => DatabaseServer::minimum('MySQL')]);
    }

    /** The token of the form, or the one /install?token=… put into the session. */
    private function tokenValid(Request $request): bool
    {
        $token = app(InstallToken::class);

        return $token->valid(self::text($request->input('token'))) || $token->valid(self::text($request->session()->get(InstallToken::SESSION_KEY)));
    }

    private function tokenNeeded(Request $request): Response
    {
        $token = app(InstallToken::class);
        $token->expected(); // creates the file the page points to, if no token is configured

        return response()->view('install.token', [
            'wrong' => $request->filled('token'),
            'configured' => $token->configured(),
            'file' => 'storage/app/private/install-token.txt',
        ], 403);
    }
}
