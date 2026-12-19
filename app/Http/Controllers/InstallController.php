<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\LoginController;
use App\Models\LoginToken;
use App\Models\Person;
use App\Support\Auth\LoginLinks;
use App\Support\Countries;
use App\Support\Finance\Currency;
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
use App\Support\Install\StagedInstallation;
use App\Support\Install\TablePrefix;
use App\Support\Mail\MailEncryption;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Schema\Tables;
use App\Support\System\DatabaseEngine;
use App\Support\System\DatabaseServer;
use App\Support\System\PublicUrl;
use App\Support\System\SetupFunctions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Web installer. Only reachable while the database is empty, and only with the one-time token (0.46.2, InstallToken):
 * /install?token=… keeps it in the session for the form.
 *
 * N2: a wizard in steps that goes on where the set-up script (steps 1–3: requirements, database, version) ended – 4 organisation,
 * 5 mail server, 6 first person with administration rights, 7 standard content and accounting. Each step is checked when it is
 * left; forward only after a valid step, back at any time, a step whose steps before are not done cannot be opened. The answers
 * are kept in the session (the password of the mail server encrypted) until step 7 installs with all of them – through the
 * one installation service of kasmin:install and the start of a container (Installer), N10 (22) in stages (StagedInstallation).
 */
class InstallController extends Controller
{
    /** The steps of this part of the wizard. */
    public const array STEPS = [4, 5, 6, 7];

    private const string WIZARD = 'install_wizard';

    /** In the session of the browser that installed: what its last page needs (lastPage()). */
    private const string FINISHED = 'install_finished';

    public function __construct(private readonly Installer $installer, private readonly Requirements $requirements) {}

    public function show(Request $request): View|RedirectResponse|Response
    {
        if ($this->installer->isInstalled()) {
            return $this->lastPage($request) ?? redirect('/');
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
        // N10 (22): the installation in stages has begun – the page shows its progress (also after a reload or in another browser).
        if (StagedInstallation::running()) {
            return view('install.show', ['step' => 7, 'running' => true, 'done' => [4, 5, 6, 7], 'data' => [], 'given' => [],
                'stepBar' => self::stepBar(7, [4, 5, 6, 7], locked: true), 'progress' => app(StagedInstallation::class)->progress()]);
        }
        $step = self::currentStep($request->integer('step') > 0 ? $request->integer('step') : null, $wizard['done']);
        $data = $wizard['data'];
        $publicUrl = self::text($data['public_url'] ?? EnvConfig::value('KASMIN_PUBLIC_URL') ?? PublicUrl::fromRequest($request));
        $given = EnvConfig::form() + InstallMail::given(); // a container (0.39) or the set-up script (02b) fill the form
        $server = app(DatabaseServer::class)->detect();
        // N10 (9, 10): proposals that resolve, with their origin; "this server" by the addresses of this computer.
        $proposals = $step === 5 ? MailSuggestions::proposals($publicUrl, $request->server->all()) : [];
        $mail = $step === 5 ? self::mailValues($data, $given, $proposals) : [];

        return view('install.show', [
            'step' => $step,
            'running' => false,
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
            // N11 (F37): the country from the language of the browser (de-AT), only as a proposal.
            'country' => self::text($data['country'] ?? $given['country'] ?? collect($request->getLanguages())->map(fn (string $l): string => Str::afterLast($l, '_'))->first(Countries::valid(...)) ?? ''),
            'publicUrlGiven' => isset($data['public_url']) || EnvConfig::value('KASMIN_PUBLIC_URL') !== null,
            // N2: the mail server – given already (only shown), proposals for the server, the sender, the warning.
            'mailGiven' => isset($given['smtp_host']) && ! $request->boolean('change_mail') && ! isset($data['mail_checked']),
            'mail' => $mail,
            'mailProposals' => $proposals,
            // N10 (13): the check of step 5 holds while the fields are those that were checked (also after "Back" from step 6).
            'mailChecked' => $step === 5 && isset($data['mail_checked']) && self::sameMail($data, $mail),
            'ownHosts' => $step === 5 ? MailSuggestions::ownHosts($proposals, $request->server->all()) : [],
            'mailWarning' => $step === 5 && MailSuggestions::warn($mail['smtp_encryption'], $mail['smtp_host'], $request->server->all()),
            'senderAddresses' => MailSuggestions::senderAddresses($publicUrl),
            'senderName' => MailSuggestions::senderName(self::text($data['organisation'] ?? $given['organisation'] ?? '')),
            // N2: the disclaimer was confirmed in step 1 of the set-up script (KASMIN_DISCLAIMER_ACCEPTED in .env).
            'disclaimerDone' => ($accepted = EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED')) !== null,
            'disclaimerAt' => $accepted !== null && ctype_digit($accepted) ? (int) $accepted : null,
            // 96A: the prefix of the tables – proposed (kasmin_) where nobody set it, else shown; 83A: what the database holds.
            // N10 (20): not shown at all when the set-up script chose it; else where it is set (.env or the environment).
            'prefixChoosable' => TablePrefix::choosable(),
            'prefix' => $prefix = TablePrefix::proposed(),
            'prefixUsed' => TablePrefix::usesPrefix(),
            'prefixFromSetup' => EnvConfig::value('KASMIN_SETUP') !== null,
            'prefixSource' => TablePrefix::source(),
            'tables' => Tables::beforeInstallation($prefix),
        ]);
    }

    /**
     * N10 (13): the fields of step 5 – what was just sent back (old input), else what was checked or entered before (the
     * session), else what the set-up script or a container gave, else the proposal: the first one (the MX of the domain), STARTTLS
     * on port 587. The sender starts empty, with proposals (N10, 12).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $given
     * @param  list<array{host: string, origin: string, local: bool, port: int, encryption: string, kind: string}>  $proposals
     * @return array{mail: string, smtp_host: string, smtp_port: string, smtp_encryption: string, smtp_username: string, mail_from_address: string, mail_from_name: string, mail_test_to: string}
     */
    private static function mailValues(array $data, array $given, array $proposals): array
    {
        $stored = is_array($data['smtp'] ?? null) ? $data['smtp'] : [];
        $first = $proposals[0] ?? null;
        $value = fn (string $field, string $key, mixed $default): string => self::text(old($field, self::text($stored[$key] ?? $given[$field] ?? $default)));

        return [
            'mail' => self::text(old('mail', self::text($data['mail'] ?? $given['mail'] ?? 'smtp'))),
            'smtp_host' => $value('smtp_host', 'host', $first['host'] ?? ''),
            'smtp_port' => $value('smtp_port', 'port', $first['port'] ?? MailEncryption::DEFAULT_PORT),
            'smtp_encryption' => MailEncryption::normal($value('smtp_encryption', 'encryption', $first['encryption'] ?? MailEncryption::DEFAULT)),
            'smtp_username' => $value('smtp_username', 'username', ''),
            'mail_from_address' => $value('mail_from_address', 'from_address', ''),
            'mail_from_name' => $value('mail_from_name', 'from_name', ''),
            'mail_test_to' => self::text(old('mail_test_to', self::text($data['mail_test_to'] ?? ''))),
        ];
    }

    /**
     * Whether the fields shown are those that were checked (the password is not shown; an empty one keeps the checked one).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $mail
     */
    private static function sameMail(array $data, array $mail): bool
    {
        $stored = is_array($data['smtp'] ?? null) ? $data['smtp'] : [];

        return ($data['mail'] ?? null) === 'smtp' && self::text($stored['host'] ?? '') === $mail['smtp_host'] && self::text($stored['port'] ?? '') === $mail['smtp_port']
            && self::text($stored['encryption'] ?? '') === $mail['smtp_encryption'] && self::text($stored['username'] ?? '') === $mail['smtp_username']
            && self::text($stored['from_address'] ?? '') === $mail['mail_from_address'] && self::text($stored['from_name'] ?? '') === $mail['mail_from_name'];
    }

    /**
     * N10 (22): one stage of the installation (StagedInstallation) – JSON for the page: how far, and at the end the last page.
     * Only with the token in the session (the page that began it, or one opened with the token).
     */
    public function run(Request $request): JsonResponse|RedirectResponse
    {
        if (! StagedInstallation::running()) {
            $installed = $this->installer->isInstalled();
            $last = $installed ? $this->lastPage($request) : null;
            if (! $request->expectsJson()) {
                return redirect($installed && $last === null ? '/' : '/install');
            }

            // The answer of the last stage was lost on its way: the page asks again and gets the last page all the same.
            return response()->json($last !== null ? ['phase' => 'done', 'percent' => 100, 'text' => __('install.run.done'), 'html' => $last->render()]
                : ['phase' => $installed ? 'done' : 'none', 'redirect' => url($installed ? '/' : '/install')]);
        }
        $data = StagedInstallation::data();
        app()->setLocale(($data['locale'] ?? 'de') === 'en' ? 'en' : 'de');
        if (! app(InstallToken::class)->valid(self::text($request->session()->get(InstallToken::SESSION_KEY)))) {
            return response()->json(['phase' => 'error', 'error' => __('install.token.needed')], 403);
        }
        try {
            $result = app(StagedInstallation::class)->step(fn () => $this->installationRequest($data));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['phase' => 'error', 'error' => __('install.run.failed', ['error' => $e->getMessage()])], 500);
        }
        $text = match ($result['phase']) {
            'migrate', 'busy' => __('install.run.migrate', ['done' => $result['done'], 'total' => $result['total']]),
            'content' => __('install.run.content'),
            default => __('install.run.done'),
        };
        $answer = ['phase' => $result['phase'], 'done' => $result['done'], 'total' => $result['total'], 'text' => $text,
            'percent' => $result['total'] === 0 ? 100 : (int) floor(90 * $result['done'] / $result['total'])];
        if ($result['phase'] === 'done' && isset($result['person'])) {
            $request->session()->forget([self::WIZARD, InstallToken::SESSION_KEY]);
            $request->session()->put(self::FINISHED, ['person' => $result['person']->id, 'until' => now()->addHour()->getTimestamp(), 'locale' => app()->getLocale(), 'page' => self::donePage($data)]);
            $answer['percent'] = 100;
            $answer['html'] = $request->expectsJson() ? $this->lastPage($request)?->render() : null;
            self::keepSession($request);
        }
        if (! $request->expectsJson()) { // without JavaScript: the form of the page sends itself again, at the end comes the last page
            return redirect('/install');
        }

        return response()->json($answer);
    }

    /**
     * Until the installation sessions are files (EnsureSchemaIsCompatible), from the next request on they are where the configuration says, by default in
     * the database: the session of this browser moves there under the same cookie, or the last page would be gone when it is loaded again.
     */
    private static function keepSession(Request $request): void
    {
        $driver = config('session.after_installation');
        if (is_string($driver) && $driver !== config('session.driver')) {
            $later = app(SessionManager::class)->driver($driver);
            assert($later instanceof Store);
            $later->setId($request->session()->getId());
            $later->replace($request->session()->all());
            $later->save();
        }
    }

    /**
     * The last page, with one login as the first administrator (N11, 29): only for the browser that installed, for an hour, until that login was used.
     * Until then it can be shown again – its first answer may be lost, and without JavaScript there is none –, each time with a new link in place of
     * the one before.
     */
    private function lastPage(Request $request): ?View
    {
        $finished = $request->session()->get(self::FINISHED);
        $left = is_array($finished) && is_int($finished['until'] ?? null) ? $finished['until'] - now()->getTimestamp() : 0;
        $person = $left > 0 && is_int($finished['person'] ?? null) ? Person::query()->find($finished['person']) : null;
        $links = LoginToken::query()->where('person_id', $person?->id)->where('purpose', LoginController::INSTALLATION);
        if (! $person instanceof Person || (clone $links)->whereNotNull('used_at')->exists()) {
            $request->session()->forget(self::FINISHED);

            return null;
        }
        app()->setLocale(($finished['locale'] ?? 'de') === 'en' ? 'en' : 'de');
        $links->update(['expires_at' => now()]);
        $open = app(LoginLinks::class)->issue($person, LoginController::INSTALLATION, minutes: (int) ceil($left / 60))['token'];

        /** @var array<string, mixed> $page as donePage() made it */
        $page = is_array($finished['page'] ?? null) ? $finished['page'] : [];

        return view('install.done', ['open' => route('install.open', $open, false)] + $page);
    }

    /**
     * N10 (10): whether a mail server typed into step 5 is this server – resolved only for the warning about "no encryption"
     * (the check of the mail server connects to it anyway). Only with the token in the session.
     */
    public function mailHost(Request $request): JsonResponse
    {
        if ($this->installer->isInstalled() || ! $this->tokenValid($request)) {
            return response()->json(['local' => null], 403);
        }
        $host = trim(self::text($request->query('host')));
        if ($host === '' || strlen($host) > 255 || preg_match('/^(?:[A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])$/', $host) !== 1) {
            return response()->json(['local' => false]);
        }

        return response()->json(['local' => MailSuggestions::isThisServer($host, MailSuggestions::ownAddresses($request->server->all()))]);
    }

    public function store(Request $request): View|RedirectResponse|Response|JsonResponse
    {
        if ($this->installer->isInstalled()) {
            return redirect('/');
        }
        $wizard = $this->wizard($request);
        app()->setLocale(($request->input('locale') ?? $wizard['data']['locale'] ?? 'de') === 'en' ? 'en' : 'de'); // messages in the chosen language
        if (! $this->tokenValid($request)) {
            return $this->tokenNeeded($request);
        }
        $step = $request->integer('step');
        if (! self::allowed($step, $wizard['done'])) {
            return redirect('/install?step='.self::currentStep(null, $wizard['done']));
        }
        if ($request->input('action') === 'back') {
            return redirect('/install?step='.max(4, $step - 1));
        }
        // N10 (13): "Check" in step 5 checks the mail server and stays on the step (N11: without loading the page again).
        if ($step === 5 && $request->input('action') === 'check') {
            return $this->checkMail($request, $wizard);
        }
        $data = match ($step) {
            4 => $request->validate([
                'locale' => ['required', 'in:de,en'],
                'organisation' => ['required', 'string', 'max:200'],
                'country' => ['nullable', 'string', Countries::rule()], 'currency' => ['nullable', Rule::in(Currency::CODES)],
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

        return $this->begin($wizard['data']);
    }

    /**
     * Step 5: the mail server. N10 (13): "Check" (checkMail()) logs in to the server – and sends a test mail to the address of the
     * field "send a test mail to" – and shows the result on the step; "Continue" takes the fields when they are the ones that
     * were checked, else only after the warning "not checked" was confirmed ("Continue without a check", next_unchecked). A mail server given by the set-up
     * script or a container is only shown ("take it like this" or "change").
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

            return ['mail' => 'smtp', 'smtp' => self::sealed(InstallMail::settings($given, $organisation)), 'mail_test' => 'given', 'mail_checked' => null];
        }
        /** @var array<string, mixed> $data */
        $data = $request->validate(InstallMail::rules(), ['smtp_host.regex' => __('install.mail.host_invalid')]);
        if (($data['mail'] ?? 'later') !== 'smtp') {
            return ['mail' => 'later', 'smtp' => null, 'mail_test' => 'none', 'mail_checked' => null];
        }
        $smtp = InstallMail::settings(self::withCheckedPassword($data, $wizard['data']), $organisation);
        $to = self::text($data['mail_test_to'] ?? '') !== '' ? EmailAddress::normalise(self::text($data['mail_test_to'])) : null;
        if (($wizard['data']['mail_checked'] ?? null) === self::fingerprint($smtp)) {
            return ['mail' => 'smtp', 'smtp' => self::sealed($smtp), 'mail_test' => 'passed', 'mail_test_to' => $wizard['data']['mail_test_to'] ?? $to];
        }
        if ($request->input('action') !== 'next_unchecked') {
            return redirect('/install?step=5')->withFragment('mail-result')->withInput($request->except('smtp_password'))->with('mail_unchecked', true);
        }

        return ['mail' => 'smtp', 'smtp' => self::sealed($smtp), 'mail_test' => 'skipped', 'mail_test_to' => null, 'mail_checked' => null];
    }

    /**
     * N10 (13): "Check" – logs in to the mail server (with an address: sends the test mail); a check that worked is kept (with the
     * fields that were checked) until a field changes. The page asks for the result as JSON and shows it next to its buttons, with the
     * password still in its field (N11); without JavaScript the step comes back with the result.
     *
     * @param  array{done: list<int>, data: array<string, mixed>}  $wizard
     */
    private function checkMail(Request $request, array $wizard): RedirectResponse|JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate(['mail' => ['required', 'in:smtp']] + InstallMail::rules(), ['smtp_host.regex' => __('install.mail.host_invalid')]);
        $smtp = InstallMail::settings(self::withCheckedPassword($data, $wizard['data']), self::text($wizard['data']['organisation'] ?? ''));
        $to = self::text($data['mail_test_to'] ?? '') !== '' ? EmailAddress::normalise(self::text($data['mail_test_to'])) : null;
        $problem = null;
        try {
            if ($to !== null) {
                app(InstallMail::class)->test($smtp, $to, app()->getLocale());
            } else {
                app(InstallMail::class)->login($smtp);
            }
        } catch (SmtpCheckFailed $e) {
            $problem = ['message' => $e->sentence(), 'details' => $e->getMessage()];
        }
        $wizard['data'] = array_merge($wizard['data'], $problem !== null ? ['mail_checked' => null]
            : ['mail' => 'smtp', 'smtp' => self::sealed($smtp), 'mail_checked' => self::fingerprint($smtp), 'mail_test_to' => $to]);
        $request->session()->put(self::WIZARD, $wizard);
        $worked = implode(' ', [(string) __('install.mail.check_worked'), (string) __($to !== null ? 'install.mail.checked_mail' : 'install.mail.checked', ['to' => (string) $to])]);
        if ($request->expectsJson()) {
            return response()->json($problem !== null ? ['ok' => false] + $problem : ['ok' => true, 'message' => $worked]);
        }
        $back = redirect('/install?step=5')->withFragment('mail-result');

        return $problem !== null ? $back->withInput($request->except('smtp_password'))->with('mail_problem', $problem) : $back->with('mail_check', $worked);
    }

    /**
     * An empty password field keeps the password of the check before (it is never shown again).
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $wizardData
     * @return array<string, mixed>
     */
    private static function withCheckedPassword(array $input, array $wizardData): array
    {
        $stored = self::unsealed($wizardData['smtp'] ?? null);
        if (self::text($input['smtp_password'] ?? '') === '' && $stored !== null && $stored['password'] !== null) {
            $input['smtp_password'] = $stored['password'];
        }

        return $input;
    }

    /**
     * What a check of the mail server covered: server, port, encryption, user, password, sender address and name – keyed with
     * the key of the installation, so that the session holds no plain hash of the password.
     *
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp
     */
    private static function fingerprint(array $smtp): string
    {
        $key = config('app.key');

        return hash_hmac('sha256', (string) json_encode([$smtp['host'], $smtp['port'], $smtp['encryption'], $smtp['username'], $smtp['password'], $smtp['from_address'], $smtp['from_name']]),
            is_string($key) ? $key : 'kasmin');
    }

    /**
     * Step 7: what the installation begins with (N11: one question – club, club with children, camp or nothing), the accounting (N2:
     * "No, invoices only" is the answer to begin with; budgets, cost centres and funds only with "Yes"), the prefix of the tables
     * and – where the set-up script did not ask – the disclaimer.
     *
     * @return array<string, mixed>
     */
    private function contentStep(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'template' => ['required', Rule::in(Defaults::TEMPLATES)],
            'accounting' => ['required', 'in:yes,no'],
            ...self::accountingRules($request),
            'disclaimer' => [EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null ? 'nullable' : 'accepted'],
        ], ['disclaimer.accepted' => __('install.disclaimer_required')]);

        return $data + ['has_db_prefix' => $request->exists('db_prefix')];
    }

    /**
     * N10 (22): the answers of all steps are complete – checked by the installation service before anything is created (a refusal
     * comes back to step 7), then the installation in stages begins and the page shows its progress.
     *
     * @param  array<string, mixed>  $data
     */
    private function begin(array $data): RedirectResponse
    {
        try {
            $this->installer->prepare($this->installationRequest($data));
        } catch (InstallationRefused $e) {
            return redirect('/install?step=7')->withErrors([$e->topic => $e->getMessage()]);
        }
        StagedInstallation::begin($data);

        return redirect('/install');
    }

    /**
     * The answers of the wizard as one request to the installation service.
     *
     * @param  array<string, mixed>  $data
     */
    private function installationRequest(array $data): InstallationRequest
    {
        $prefix = ! TablePrefix::choosable() ? null : (($data['has_db_prefix'] ?? false) === true ? trim(self::text($data['db_prefix'] ?? '')) : Tables::PROPOSED_PREFIX);

        return new InstallationRequest(
            organisation: self::text($data['organisation'] ?? null), locale: self::text($data['locale'] ?? null),
            adminName: self::text($data['admin_name'] ?? null), adminEmail: self::text($data['admin_email'] ?? null), template: self::text($data['template'] ?? 'club'),
            accounting: self::accounting($data), mail: self::unsealed($data['smtp'] ?? null), publicUrl: self::text($data['public_url'] ?? null), prefix: $prefix,
            disclaimer: EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null ? 'setup' : 'web',
            country: self::text($data['country'] ?? null) !== '' ? self::text($data['country']) : null, currency: self::text($data['currency'] ?? null) !== '' ? self::text($data['currency']) : null,
        );
    }

    /**
     * The last page: the version, the mail server and the commands of the cron job.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function donePage(array $data): array
    {
        return ['version' => config('kasmin.version'), 'mailTest' => self::unsealed($data['smtp'] ?? null) === null ? 'none' : self::text($data['mail_test'] ?? 'passed'),
            'mailTestTo' => $data['mail_test_to'] ?? null, 'adminEmail' => EmailAddress::normalise(self::text($data['admin_email'] ?? null))];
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
    public static function stepBar(int $current, array $done, bool $locked = false): string
    {
        SetupFunctions::load();
        $links = array_values(array_filter(self::STEPS, fn (int $s) => self::allowed($s, $done)));

        return \ks_step_bar($current, [1, 2, 3, ...$done], app()->getLocale(), $locked, $links, url('/install').'?step=');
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
