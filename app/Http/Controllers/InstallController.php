<?php

namespace App\Http\Controllers;

use App\Support\Install\Defaults;
use App\Support\Install\EnvConfig;
use App\Support\Install\Installer;
use App\Support\Install\InstallMail;
use App\Support\Install\InstallToken;
use App\Support\Install\Requirements;
use App\Support\Install\TablePrefix;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Schema\Tables;
use App\Support\System\DatabaseEngine;
use App\Support\System\DatabaseServer;
use App\Support\System\Disclaimer;
use App\Support\System\PublicUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Web installer. Only reachable while the database is empty, and only with the one-time token (0.46.2, InstallToken):
 * /install?token=… keeps it in the session for the form.
 */
class InstallController extends Controller
{
    public function __construct(private readonly Installer $installer, private readonly Requirements $requirements) {}

    public function show(Request $request): View|RedirectResponse|Response
    {
        if ($this->installer->isInstalled()) {
            return redirect('/');
        }
        $lang = $request->query('lang', EnvConfig::value('KASMIN_LOCALE')); // a container may give the language
        app()->setLocale($lang === 'en' ? 'en' : 'de');
        if ($request->filled('token')) {
            $request->session()->put(InstallToken::SESSION_KEY, (string) $request->query('token'));
        }
        if (! $this->tokenValid($request)) {
            return $this->tokenNeeded($request);
        }

        return view('install.show', [
            'checks' => $this->requirements->check(),
            'passes' => $this->requirements->passes(),
            'innodb' => app(DatabaseEngine::class)->innoDbAvailable() !== false,
            'databaseTooOld' => app(DatabaseServer::class)->supported() === false ? $this->databaseTooOld() : null,
            // In a container the KASMIN_* variables fill the form (0.39); the mail server also from the set-up script (02b).
            'given' => EnvConfig::form() + InstallMail::given(),
            // 02e: the public address – the variable of a container, else the address this page was opened with.
            'publicUrl' => EnvConfig::value('KASMIN_PUBLIC_URL') ?? PublicUrl::fromRequest($request),
            'publicUrlGiven' => EnvConfig::value('KASMIN_PUBLIC_URL') !== null,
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
        app()->setLocale($request->input('locale') === 'en' ? 'en' : 'de'); // messages in the chosen language
        if (! $this->tokenValid($request)) {
            return $this->tokenNeeded($request);
        }
        $data = $request->validate([
            'locale' => ['required', 'in:de,en'],
            'defaults' => ['required', 'in:yes,de,en,none'],
            'template' => ['nullable', 'in:'.implode(',', Defaults::TEMPLATES)],
            'organisation' => ['required', 'string', 'max:200'],
            'admin_name' => ['required', 'string', 'max:200'],
            'admin_email' => ['required', 'email', 'max:254'],
            // 02e: the public address the form shows for confirmation; left out (an older form), the address of this request.
            'public_url' => ['nullable', 'string', 'max:200', function (string $attribute, mixed $value, \Closure $fail) {
                if (($problem = PublicUrl::problem((string) $value)) !== null) {
                    $fail($problem);
                }
            }],
            // 0.39 (Q3b): the accounting and, with it, budgets, cost centres and funds (left out: as before, accounting on, the others off).
            'accounting' => ['sometimes', 'in:yes,no'],
            'budgets' => ['sometimes', 'boolean'], 'cost_centers' => ['sometimes', 'boolean'],
            'funds' => ['sometimes', 'boolean', function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                if ($request->boolean('funds') && $request->input('accounting', 'yes') === 'yes' && ! $request->boolean('cost_centers')) {
                    $fail(__('install.funds_need_cost_centers'));
                }
            }],
            // 96A: the prefix of the tables, where the installer may choose it (TablePrefix::choosable()).
            'db_prefix' => ['nullable', 'string', 'max:'.Tables::MAX_PREFIX, function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || ! Tables::validPrefix($value)) {
                    $fail(__('install.prefix.invalid', ['max' => Tables::MAX_PREFIX]));
                }
            }],
            // N4: the disclaimer is confirmed before anything is installed.
            'disclaimer' => ['accepted'],
            // 02b: the mail server for the mail with the login link (tested below).
            ...InstallMail::rules(),
        ], ['disclaimer.accepted' => __('install.disclaimer_required'), 'smtp_host.regex' => __('install.mail.host_invalid')]);
        app()->setLocale($data['locale']);

        // R26: without InnoDB nothing is installed – with a message that says why.
        if (app(DatabaseEngine::class)->innoDbAvailable() === false) {
            return back()->withInput()->withErrors(['database' => __('install.innodb_missing')]);
        }
        // 0.46.2: MariaDB 10.11 / MySQL 8.4 or newer.
        if (app(DatabaseServer::class)->supported() === false) {
            return back()->withInput()->withErrors(['database' => $this->databaseTooOld()]);
        }
        if (! $this->requirements->passes()) {
            return back()->withErrors(['requirements' => __('install.requirements_failed')]);
        }
        // 96A/83A: tables of other applications are left alone; a table that Kasmin is about to create stops the installation
        // half way – said before anything happens, with the way out.
        // An empty field is no prefix; a form without the field (older) gets the proposal.
        $prefix = ! TablePrefix::choosable() ? Tables::prefix() : ($request->exists('db_prefix') ? $request->string('db_prefix')->trim()->toString() : Tables::PROPOSED_PREFIX);
        if (($conflicting = Tables::conflicting($prefix)) !== []) {
            return back()->withInput($request->except('smtp_password'))->withErrors(['database' => __('install.tables.conflicting', [
                'count' => count($conflicting), 'tables' => self::names($conflicting), 'prefix' => $prefix === '' ? __('install.prefix.none') : $prefix,
            ])]);
        }

        // 02b: the mail server is tested last – a login at the server and a test mail to the first administrator. On failure the
        // form comes back with the answer of the server (without the password); the test can be skipped knowingly.
        $mail = null;
        $test = 'none';
        if (($data['mail'] ?? 'later') === 'smtp') {
            $mail = InstallMail::settings($data, $data['organisation']);
            $test = $request->boolean('mail_skip_test') ? 'skipped' : 'passed';
            if ($test === 'passed') {
                try {
                    app(InstallMail::class)->test($mail, mb_strtolower($data['admin_email']), $data['locale']);
                } catch (SmtpCheckFailed $e) {
                    return back()->withInput($request->except('smtp_password'))->withErrors(['mail' => InstallMail::failure($e, mb_strtolower($data['admin_email']))]);
                }
            }
        }

        if ($prefix !== Tables::prefix()) {
            try {
                TablePrefix::choose($prefix); // written to .env before the first table is created
            } catch (\RuntimeException $e) {
                return back()->withInput($request->except('smtp_password'))->withErrors(['database' => $e->getMessage()]);
            }
        }
        $accounting = ['accounting' => ($data['accounting'] ?? 'yes') === 'yes', 'budgets' => $request->boolean('budgets'), 'cost_centers' => $request->boolean('cost_centers'), 'funds' => $request->boolean('funds')];
        $this->installer->install($data['organisation'], $data['locale'], $data['defaults'] === 'none' ? 'none' : $data['locale'], $data['admin_name'], $data['admin_email'], $data['template'] ?? 'camp', $accounting, $mail);
        PublicUrl::confirm((string) ($data['public_url'] ?? PublicUrl::fromRequest($request)));
        app(Disclaimer::class)->accept('web', $data['admin_name'].' <'.mb_strtolower($data['admin_email']).'>');
        app(InstallToken::class)->forget();
        InstallMail::forgetEnv(); // the data of the set-up script are in the database now
        $request->session()->forget(InstallToken::SESSION_KEY);

        return view('install.done', ['version' => config('kasmin.version'), 'mailTest' => $test, 'adminEmail' => mb_strtolower($data['admin_email'])]);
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
        $token = trim((string) $request->input('token'));
        if (! app(InstallToken::class)->valid($token)) {
            return $this->tokenNeeded($request);
        }
        $request->session()->regenerate();
        $request->session()->put(InstallToken::SESSION_KEY, $token);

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

    private function databaseTooOld(): string
    {
        $server = app(DatabaseServer::class)->detect();

        return (string) __('install.database_too_old', ['server' => $server === null ? '?' : $server['kind'].' '.$server['version'], 'mariadb' => DatabaseServer::minimum('MariaDB'), 'mysql' => DatabaseServer::minimum('MySQL')]);
    }

    /** The token of the form, or the one /install?token=… put into the session. */
    private function tokenValid(Request $request): bool
    {
        $token = app(InstallToken::class);

        return $token->valid((string) $request->input('token')) || $token->valid((string) $request->session()->get(InstallToken::SESSION_KEY));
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
