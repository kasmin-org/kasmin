<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\LoginController;
use App\Models\LoginToken;
use App\Models\Person;
use App\Support\Auth\LoginLinks;
use App\Support\Countries;
use App\Support\Dns\DnsName;
use App\Support\Finance\Currency;
use App\Support\Input\EmailAddress;
use App\Support\Input\EmailWithDomain;
use App\Support\Input\PlainMailbox;
use App\Support\Install\Defaults;
use App\Support\Install\DirectMail;
use App\Support\Install\EnvConfig;
use App\Support\Install\InstallationRefused;
use App\Support\Install\InstallationRequest;
use App\Support\Install\Installer;
use App\Support\Install\InstallMail;
use App\Support\Install\InstallToken;
use App\Support\Install\MailStep;
use App\Support\Install\MailSuggestions;
use App\Support\Install\Requirements;
use App\Support\Install\StagedInstallation;
use App\Support\Install\TablePrefix;
use App\Support\Mail\Direct\DirectReport;
use App\Support\Mail\Direct\DkimKey;
use App\Support\Mail\MailEncryption;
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
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Web installer. Only reachable while the database is empty, and only with the one-time token (0.46.2, InstallToken):
 * /install?token=… keeps it in the session for the form.
 *
 * A wizard in steps that goes on where the set-up script (steps 1–3: requirements, database, version) ended – 4 organisation,
 * 5 first person with administration rights, 6 sending e-mails (MailStep: proved with a code to that person), 7 standard content and
 * accounting. Each step is checked when it is left; forward only after a valid step, back at any time, a step whose steps before are not
 * done cannot be opened. What was typed is kept in the session, also when somebody goes back or changes the language of the page (the
 * password of the mail server encrypted), until step 7 installs with all of it – through the
 * one installation service of kasmin:install and the start of a container (Installer), or in stages (StagedInstallation).
 *
 * @phpstan-import-type Smtp from InstallMail
 */
class InstallController extends Controller
{
    /** The steps of this part of the wizard. */
    public const array STEPS = [4, 5, 6, 7];

    private const string WIZARD = 'install_wizard';

    /** In the session: the language of the page, which need not be the one of the installation. */
    private const string LANGUAGE = 'install_language';

    /** The fields of the steps before and after the mail step, for what was typed but not sent on yet. */
    private const array FIELDS = [
        4 => ['organisation', 'country', 'currency', 'place_directory', 'public_url', 'locale'],
        5 => ['admin_first_name', 'admin_last_name', 'admin_email'],
        7 => ['template', 'accounting', 'db_prefix'],
    ];

    /** In the session of the browser that installed: what its last page needs (lastPage()). */
    private const string FINISHED = 'install_finished';

    public function __construct(private readonly Installer $installer, private readonly Requirements $requirements) {}

    public function show(Request $request): View|RedirectResponse|Response
    {
        if ($this->installer->isInstalled()) {
            return $this->lastPage($request) ?? redirect('/');
        }
        $wizard = $this->wizard($request);
        if ($request->filled('token')) {
            $request->session()->put(InstallToken::SESSION_KEY, self::text($request->query('token')));
        }
        $this->language($request, $request->query('lang'));
        if (! $this->tokenValid($request)) {
            return $this->tokenNeeded($request);
        }
        // The installation in stages has begun – the page shows its progress (also after a reload or in another browser).
        if (StagedInstallation::running()) {
            return view('install.show', ['step' => 7, 'running' => true, 'done' => [4, 5, 6, 7], 'data' => [], 'given' => [],
                'stepBar' => self::stepBar(7, [4, 5, 6, 7], locked: true), 'progress' => app(StagedInstallation::class)->progress()]);
        }
        $step = self::currentStep($request->integer('step') > 0 ? $request->integer('step') : null, $wizard['done']);
        $data = $wizard['typed'][$step] + $wizard['data'];
        $publicUrl = self::text($data['public_url'] ?? EnvConfig::value('KASMIN_PUBLIC_URL') ?? PublicUrl::fromRequest($request));
        $given = EnvConfig::form(); // a container (0.39) fills the form
        $server = app(DatabaseServer::class)->detect();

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
            // The public address – the variable of a container, else the address this page was opened with.
            'publicUrl' => $publicUrl,
            // The country as entered or given, else the usual one of the language of this page, as a proposal.
            'country' => self::text(array_key_exists('country', $data) ? $data['country'] : $given['country'] ?? Countries::PROPOSED[app()->getLocale()] ?? ''),
            'publicUrlGiven' => isset($data['public_url']) || EnvConfig::value('KASMIN_PUBLIC_URL') !== null,
            // The disclaimer was confirmed in step 1 of the set-up script (KASMIN_DISCLAIMER_ACCEPTED in .env).
            'disclaimerDone' => ($accepted = EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED')) !== null,
            'disclaimerAt' => $accepted !== null && ctype_digit($accepted) ? (int) $accepted : null,
            // The prefix of the tables – proposed (kasmin_) where nobody set it, else shown; What the database holds.
            // Not shown at all when the set-up script chose it; else where it is set (.env or the environment).
            'prefixChoosable' => TablePrefix::choosable(),
            'prefix' => $prefix = TablePrefix::proposed(),
            'prefixUsed' => TablePrefix::usesPrefix(),
            'prefixFromSetup' => EnvConfig::value('KASMIN_SETUP') !== null,
            'prefixSource' => TablePrefix::source(),
            'tables' => Tables::beforeInstallation($prefix),
        ] + ($step === 6 ? $this->mailPage($request, $wizard['data'], $publicUrl) : []));
    }

    /**
     * What step 6 shows. Its fields are what was typed before, else what the set-up script or a container gave, else the proposal: the first
     * one (the MX of the domain), STARTTLS on port 587. The sender starts empty, with proposals.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mailPage(Request $request, array $data, string $publicUrl): array
    {
        $mail = $this->mailStep($request, $data);
        $given = InstallMail::given();
        // Proposals that resolve, with their origin; "this server" by the addresses of this computer.
        $proposals = MailSuggestions::proposals($publicUrl, $request->server->all());
        $first = $proposals[0] ?? null;
        $senders = MailSuggestions::senderAddresses($publicUrl);
        $values = [
            'delivery' => 'smtp',
            'smtp_host' => $first['host'] ?? '',
            'smtp_port' => (string) ($first['port'] ?? MailEncryption::DEFAULT_PORT),
            'smtp_encryption' => $first['encryption'] ?? MailEncryption::DEFAULT,
            'smtp_username' => '',
            'mail_from_address' => '',
            'mail_from_name' => MailSuggestions::senderName(self::text($data['organisation'] ?? '')),
        ];
        if (isset($given['smtp_encryption']) && ! isset($given['smtp_port'])) {
            $given['smtp_port'] = (string) MailEncryption::PORTS[MailEncryption::normal($given['smtp_encryption'])];
        }
        foreach ($values as $field => $proposed) {
            $typed = $mail->typed($field);
            $values[$field] = $typed === null || ($typed === '' && $field === 'mail_from_name') ? $given[$field] ?? $proposed : $typed;
        }
        $values['smtp_encryption'] = MailEncryption::normal($values['smtp_encryption']);

        $password = $mail->hasPassword() || InstallMail::givenPassword($values['smtp_host'], $values['smtp_username']) !== null;

        return [
            'mail' => $values,
            'mailStep' => $mail,
            // Only the code is missing: the server and the sender were given, and the password where there is a user name.
            'mailGiven' => isset($given['smtp_host'], $given['mail_from_address']) && ($password || ! isset($given['smtp_username'])) && $mail->typed('delivery') === null,
            'passwordGiven' => $password && ! $mail->hasPassword(),
            'mailProposals' => $proposals,
            'ownHosts' => MailSuggestions::ownHosts($proposals, $request->server->all()),
            'mailWarning' => MailSuggestions::warn($values['smtp_encryption'], $values['smtp_host'], $request->server->all()),
            'senderAddresses' => $senders,
            'said' => $mail->said(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function mailStep(Request $request, array $data): MailStep
    {
        $session = $request->session();
        assert($session instanceof Store);

        return new MailStep($session, EmailAddress::normalise(self::text($data['admin_email'] ?? '')), self::text($data['organisation'] ?? ''));
    }

    /** The language of the page: the one just chosen, else the one of this browser, else that of the installation or of a container. */
    private function language(Request $request, mixed $chosen = null): void
    {
        $chosen = $chosen === 'de' || $chosen === 'en' ? $chosen : null;
        if ($chosen !== null && $this->tokenValid($request)) {
            $request->session()->put(self::LANGUAGE, $chosen);
        }
        $language = $chosen ?? $request->session()->get(self::LANGUAGE) ?? $this->wizard($request)['data']['locale'] ?? EnvConfig::value('KASMIN_LOCALE');
        app()->setLocale($language === 'en' ? 'en' : 'de');
    }

    /**
     * One stage of the installation (StagedInstallation) – JSON for the page: how far, and at the end the last page.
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
        $this->language($request, $request->session()->get(self::LANGUAGE) ?? $data['locale'] ?? null);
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
            $request->session()->forget([self::WIZARD, self::LANGUAGE, InstallToken::SESSION_KEY]);
            MailStep::forget($request->session());
            $request->session()->put(self::FINISHED, ['person' => $result['person']->id, 'until' => now()->addHour()->getTimestamp(), 'locale' => app()->getLocale()]);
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
     * The last page, with one login as the first administrator: only for the browser that installed, for an hour, until that login was used.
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

        return view('install.done', ['open' => route('install.open', $open, false), 'version' => config('kasmin.version')]);
    }

    /**
     * Whether a mail server typed into step 6 is this server – resolved only for the warning about "no encryption"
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
        if (! $this->tokenValid($request)) {
            $this->language($request, $request->input('locale'));

            return $this->tokenNeeded($request);
        }
        $this->language($request);
        $step = $request->integer('step');
        if (! self::allowed($step, $wizard['done'])) {
            if ($wizard['done'] === [] && in_array($step, self::STEPS, true) && $request->session()->get(InstallToken::SESSION_KEY) === null) {
                // The session ended while the page was open. Its form holds the token and what was typed: the person begins again with that.
                $request->session()->put(InstallToken::SESSION_KEY, self::text($request->input('token')));
                $request->session()->flash('install_ended', true);
                $this->keepTyped($request, $wizard, $step, false);
            }
            $address = url('/install?step='.self::currentStep(null, $wizard['done']));

            return $request->expectsJson() ? response()->json(['redirect' => $address]) : redirect($address);
        }
        // Back, or another language of the page: what was typed stays, right or wrong.
        $action = self::text($request->input('action'));
        $lang = str_starts_with($action, 'lang-') ? substr($action, 5) : null;
        if ($lang !== null || in_array($action, ['back', 'address'], true)) {
            $this->keepTyped($request, $wizard, $step, $lang !== null);
            $this->language($request, $lang);

            return redirect('/install?step='.($lang !== null ? $step : max(4, $step - 1)));
        }
        if ($step === 6) {
            return $this->sendMails($request, $wizard);
        }
        if ($step === 4) {
            $this->language($request, $request->input('locale')); // messages in the chosen language
        }
        $data = match ($step) {
            4 => $request->validate([
                'locale' => ['required', 'in:de,en'],
                'organisation' => ['required', 'string', 'max:200'],
                'country' => ['nullable', 'string', Countries::rule()], 'currency' => ['nullable', Rule::in(Currency::CODES)],
                'place_directory' => ['nullable', 'boolean'],
                // The public address the form shows for confirmation.
                'public_url' => ['required', 'string', 'max:200', function (string $attribute, mixed $value, \Closure $fail) {
                    if (($problem = PublicUrl::problem(self::text($value))) !== null) {
                        $fail($problem);
                    }
                }],
            ]),
            5 => $request->validate(['admin_first_name' => ['required', 'string', 'max:100'], 'admin_last_name' => ['required', 'string', 'max:100'], 'admin_email' => ['required', 'email', new EmailWithDomain, new PlainMailbox, 'max:254']], ['admin_email.email' => __('public.email_invalid')],
                attributes: ['admin_first_name' => __('install.admin_first_name'), 'admin_last_name' => __('install.admin_last_name'), 'admin_email' => __('install.admin_email')]),
            default => $this->contentStep($request),
        };
        /** @var array<string, mixed> $data */
        $wizard['data'] = array_merge($wizard['data'], $data);
        $wizard['typed'][$step] = [];
        $this->done($request, $wizard, $step);
        if ($step < 7) {
            return redirect('/install?step='.($step + 1));
        }

        return $this->begin($wizard['data'] + ['mail' => $this->sealed($this->mailStep($request, $wizard['data'])->way())]);
    }

    /**
     * Step 6: "Check" (a field "check") looks whether direct delivery works, "Send code" (send) checks the way of sending and sends the code,
     * "Continue" (next) takes the code; only a right one leads on. The page asks for the answer as JSON and puts the parts that changed in
     * their places, with the password still in its field; without JavaScript the step comes back with the result.
     *
     * @param  array{done: list<int>, data: array<string, mixed>, typed: array<int, array<string, mixed>>}  $wizard
     */
    private function sendMails(Request $request, array $wizard): RedirectResponse|JsonResponse
    {
        $mail = $this->mailStep($request, $wizard['data']);
        $check = self::text($request->input('check'));
        $action = $check !== '' ? 'check' : self::text($request->input('action'));
        $input = $request->all();
        if (self::text($input['delivery'] ?? '') === 'direct' && self::text($input['mail_from_address'] ?? '') === '') {
            // The checks are about the domain of the sender: without JavaScript the proposal is not in the field yet.
            $input['mail_from_address'] = MailSuggestions::senderAddress(self::text($wizard['data']['public_url'] ?? ''));
        }
        $mail->exclusively($action === 'check' ? 'check:'.$check : $action, $input, fn (MailStep $mail) => match ($action) {
            'check' => $mail->check($check),
            'send' => $mail->send(),
            'use_server' => $mail->choose('smtp'),
            default => $mail->enter(self::text($request->input('code'))),
        }, fn (array $session): string => EmailAddress::normalise(self::text(data_get($session, self::WIZARD.'.data.admin_email'))));
        if ($mail->superseded) {
            return $request->expectsJson() ? response()->json(['redirect' => url('/install')]) : redirect('/install');
        }
        $next = $action === 'next' && $mail->proved();
        if ($next) {
            $this->done($request, $this->wizard($request), 6);
        }
        if (! $request->expectsJson()) {
            return $next ? redirect('/install?step=7') : redirect('/install?step=6')->withFragment($action === 'check' ? 'mail-direct' : 'mail-result');
        }
        if ($next) {
            return response()->json(['redirect' => url('/install?step=7')]);
        }
        $said = $mail->said();

        return response()->json(['kind' => $said['kind'] ?? '', 'text' => $said['text'] ?? '', 'fields' => (object) ($said['fields'] ?? []), 'again' => $mail->again, 'parts' => [
            'mail-direct' => view('install.mail-direct', ['mailStep' => $mail, 'said' => $said])->render(),
            'mail-result' => view('install.mail-code', ['mailStep' => $mail, 'said' => $said])->render(),
        ]]);
    }

    /**
     * Keeps what was typed into a step that is left without being checked.
     *
     * @param  array{done: list<int>, data: array<string, mixed>, typed: array<int, array<string, mixed>>}  $wizard
     */
    private function keepTyped(Request $request, array $wizard, int $step, bool $otherLanguage): void
    {
        if ($step === 6) {
            $this->mailStep($request, $wizard['data'])->take($request->all());

            return;
        }
        $typed = [];
        foreach (self::FIELDS[$step] ?? [] as $field) {
            if (is_scalar($value = $request->input($field))) {
                $typed[$field] = mb_substr(mb_scrub((string) $value), 0, 300);
            }
        }
        // What only follows the language of the page is no answer yet: the language of the installation and the country.
        $country = Countries::PROPOSED[app()->getLocale()] ?? '';
        if ($step === 4 && $otherLanguage && ($typed['locale'] ?? '') === app()->getLocale() && ! isset($wizard['data']['locale'])) {
            unset($typed['locale']);
            if (($typed['country'] ?? '') === $country) {
                unset($typed['country'], $typed['currency']);
            }
        }
        $wizard['typed'][$step] = $typed;
        $request->session()->put(self::WIZARD, $wizard);
    }

    /** @param  array{done: list<int>, data: array<string, mixed>, typed: array<int, array<string, mixed>>}  $wizard */
    private function done(Request $request, array $wizard, int $step): void
    {
        $wizard['done'] = array_values(array_unique([...$wizard['done'], $step]));
        $request->session()->put(self::WIZARD, $wizard);
    }

    /**
     * Step 7: what the installation begins with (one question – club, club with children, camp or nothing), the accounting (
     * "No, invoices only" is the answer to begin with), the prefix of the tables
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
            ...self::prefixRules(),
            'disclaimer' => [EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null ? 'nullable' : 'accepted'],
        ], ['disclaimer.accepted' => __('install.disclaimer_required')]);

        return $data + ['has_db_prefix' => $request->exists('db_prefix')];
    }

    /**
     * The answers of all steps are complete – checked by the installation service before anything is created (a refusal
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
            adminFirstName: self::text($data['admin_first_name'] ?? null), adminLastName: self::text($data['admin_last_name'] ?? null), adminEmail: self::text($data['admin_email'] ?? null), template: self::text($data['template'] ?? 'club'),
            accounting: self::accounting($data), mail: self::unsealed($data['mail'] ?? null), publicUrl: self::text($data['public_url'] ?? null), prefix: $prefix,
            disclaimer: EnvConfig::value('KASMIN_DISCLAIMER_ACCEPTED') !== null ? 'setup' : 'web',
            country: self::text($data['country'] ?? null) !== '' ? self::text($data['country']) : null, currency: self::text($data['currency'] ?? null) !== '' ? self::text($data['currency']) : null,
            placeDirectory: (bool) ($data['place_directory'] ?? true), addressProved: true, // step 7 opens only with the code of step 6
        );
    }

    /**
     * The set-up script sends the one-time token here in a POST request (and so does the form of the token page): it is kept
     * in the session and /install opens without it in the address – so it is neither in the access log of the web server nor in
     * the history of the browser or a Referer. A wrong token shows the token page (403).
     */
    public function handover(Request $request): RedirectResponse|Response
    {
        if ($this->installer->isInstalled()) {
            return redirect('/');
        }
        $lang = $request->input('lang') === 'en' ? 'en' : 'de';
        $this->language($request, $lang);
        $token = trim(self::text($request->input('token')));
        if (! app(InstallToken::class)->valid($token)) {
            return $this->tokenNeeded($request);
        }
        $request->session()->regenerate();
        $request->session()->put(InstallToken::SESSION_KEY, $token);
        $request->session()->forget(self::WIZARD);
        MailStep::forget($request->session());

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
     * The bar of all seven steps (the one of the set-up script, ks_step_bar()): 1–3 are done in the set-up script and cannot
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

    /** @return array<string, list<mixed>> the prefix of the tables */
    private static function prefixRules(): array
    {
        return [
            // The prefix of the tables, where the installer may choose it (TablePrefix::choosable()).
            'db_prefix' => ['nullable', 'string', 'max:'.Tables::MAX_PREFIX, function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || ! Tables::validPrefix($value)) {
                    $fail(__('install.prefix.invalid', ['max' => Tables::MAX_PREFIX]));
                }
            }],
        ];
    }

    /**
     * The answer about the accounting (0.39); budgets, cost centres and funds are switched on later in the settings.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, bool>
     */
    private static function accounting(array $data): array
    {
        return ['accounting' => ($data['accounting'] ?? 'no') === 'yes'];
    }

    /**
     * The way of sending for the stages of the installation, which keep it in a file: the password and the key encrypted with the key of the
     * installation.
     *
     * @param  Smtp|DirectMail|null  $way
     * @return array<string, mixed>|null
     */
    private function sealed(array|DirectMail|null $way): ?array
    {
        if ($way instanceof DirectMail) {
            return ['direct' => true, 'from_address' => $way->fromAddress, 'from_name' => $way->fromName, 'selector' => $way->dkim?->selector,
                'key' => $way->dkim === null ? null : Crypt::encryptString($way->dkim->private), 'report' => $way->report?->toArray()];
        }

        return $way === null ? null : ['password' => $way['password'] === null ? null : Crypt::encryptString($way['password'])] + $way;
    }

    /** @return Smtp|DirectMail|null */
    private static function unsealed(mixed $way): array|DirectMail|null
    {
        if (! is_array($way)) {
            return null;
        }
        $from = self::text($way['from_address'] ?? null);
        $name = is_string($way['from_name'] ?? null) ? $way['from_name'] : null;
        if (($way['direct'] ?? false) === true) {
            $domain = DnsName::ofAddress($from);
            $key = is_string($way['key'] ?? null) && is_string($way['selector'] ?? null) && $domain !== null ? new DkimKey(Crypt::decryptString($way['key']), $domain, $way['selector']) : null;

            return new DirectMail($from, $name, $key, DirectReport::fromArray($way['report'] ?? null));
        }

        return ['host' => self::text($way['host'] ?? null), 'port' => is_numeric($way['port'] ?? null) ? (int) $way['port'] : 25, 'encryption' => MailEncryption::normal($way['encryption'] ?? 'ssl'),
            'username' => is_string($way['username'] ?? null) ? $way['username'] : null,
            'password' => is_string($way['password'] ?? null) ? Crypt::decryptString($way['password']) : null, 'from_address' => $from, 'from_name' => $name];
    }

    /**
     * The answers of the session. Step 6 is done only as long as its code proves the address and the way of sending as they are now.
     *
     * @return array{done: list<int>, data: array<string, mixed>, typed: array<int, array<string, mixed>>}
     */
    private function wizard(Request $request): array
    {
        $wizard = $request->session()->get(self::WIZARD);
        $wizard = is_array($wizard) ? $wizard : [];
        $data = self::keyed($wizard['data'] ?? null);
        $done = array_values(array_filter((array) ($wizard['done'] ?? []), is_int(...)));
        if (in_array(6, $done, true) && ! $this->mailStep($request, $data)->proved()) {
            $done = array_values(array_diff($done, [6]));
        }
        $typed = [];
        foreach (self::STEPS as $step) {
            $typed[$step] = self::keyed(is_array($wizard['typed'] ?? null) ? $wizard['typed'][$step] ?? null : null);
        }

        return ['done' => $done, 'data' => $data, 'typed' => $typed];
    }

    /** @return array<string, mixed> */
    private static function keyed(mixed $values): array
    {
        $result = [];
        foreach (is_array($values) ? $values : [] as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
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
