@extends('layouts.plain')

@section('title', __('install.title'))
{{-- N10 (4, 7): as wide as the set-up script (42rem), on a neutral background with dark text. --}}
@section('width', 'max-w-2xl')
@section('body_class', 'bg-kasmin-page text-kasmin-text')
@section('card', 'ring-kasmin-line')

@section('content')
    @php
        $input = 'ki-input';
        $old = fn (string $key, mixed $default = null) => old($key, $data[$key] ?? $default);
        $docs = \App\Support\System\Docs::url('getting-started/web-hosting');
        $installDocs = \App\Support\System\Docs::url('operations/installation');
        $mailAnchor = app()->getLocale() === 'de' ? 'mailserver' : 'mail-server';
    @endphp
    {{-- N10 (5, 6, 7; colours variant 1): the bar of the steps brings its styles (ks_step_bar_css()), the palette and its contrast
         come from ks_palette_css() – both in kasmin-setup.php, so that both parts of the installer look the same. --}}
    <style>
        {{ \ks_palette_css() }}
        .ki-input { width: 100%; border: 1px solid var(--ks-field); border-radius: .5rem; padding: .5rem .75rem; background: var(--ks-surface); color: var(--ks-text); }
        .ki-hint { color: var(--ks-muted); }
        .ki-btn { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; min-height: 2.75rem; padding: .65rem 1.1rem; border-radius: .5rem;
            border: 2px solid var(--ks-primary); background: var(--ks-primary); color: var(--ks-on-primary); font-weight: 600; cursor: pointer; text-decoration: none; }
        .ki-btn:hover:not(:disabled) { background: var(--ks-primary-hover); border-color: var(--ks-primary-hover); }
        .ki-btn:disabled { opacity: .55; cursor: not-allowed; }
        .ki-btn.ki-secondary { background: var(--ks-surface); color: var(--ks-text); border-color: var(--ks-field); }
        .ki-btn.ki-secondary:hover:not(:disabled) { background: var(--ks-page); color: var(--ks-text); border-color: var(--ks-text); }
        .ki-chip { border: 1px solid var(--ks-field); border-radius: .375rem; padding: .15rem .5rem; background: var(--ks-surface); color: var(--ks-text); cursor: pointer; }
        .ki-chip:hover { background: var(--ks-page); border-color: var(--ks-text); }
        .ki-install a { color: var(--ks-link); text-decoration: underline; text-underline-offset: .15em; }
        .ki-install a.ki-btn { color: var(--ks-on-primary); text-decoration: none; }
        .ki-install a.ki-btn.ki-secondary { color: var(--ks-text); }
        .ki-install a:hover { text-decoration-thickness: 2px; }
        .ki-install a:focus-visible, .ki-install button:focus-visible, .ki-install input:focus-visible, .ki-install select:focus-visible, .ki-install textarea:focus-visible, .ki-install summary:focus-visible {
            outline: 3px solid var(--ks-focus); outline-offset: 2px; }
        .ki-explain { background: var(--ks-info-bg); color: var(--ks-info-text); border-left: 4px solid var(--ks-info-edge); border-radius: .5rem; padding: .75rem; }
        .ki-warning { background: var(--ks-warning-bg); color: var(--ks-warning-text); border-left: 4px solid var(--ks-warning-edge); border-radius: .5rem; padding: .75rem; }
        .ki-error { background: var(--ks-error-bg); color: var(--ks-error-text); border-left: 4px solid var(--ks-error-edge); border-radius: .5rem; padding: .75rem; }
        .ki-ok { background: var(--ks-success-bg); color: var(--ks-success-text); border-left: 4px solid var(--ks-success-edge); border-radius: .5rem; padding: .75rem; }
        :is(.ki-explain, .ki-warning, .ki-error, .ki-ok) a:not(.ki-btn) { color: inherit; }
        .ki-box { border: 1px solid var(--ks-line); border-radius: .5rem; padding: .75rem; }
        .ki-dialog { width: min(32rem, calc(100vw - 2rem)); margin: auto; padding: 1.25rem; border: 1px solid var(--ks-line); border-radius: .75rem; background: var(--ks-surface); color: var(--ks-text); }
        .ki-dialog::backdrop { background: rgb(0 0 0 / .5); }
        .ki-bar { height: 1.2rem; background: var(--ks-step-current-bg); border: 1px solid var(--ks-field); border-radius: .6rem; overflow: hidden; }
        .ki-bar > div { height: 100%; background: var(--ks-primary); transition: width .3s; }
        [hidden] { display: none !important; }
    </style>
    <div class="ki-install">
    <div class="mb-4 flex justify-end gap-3 text-sm">
        <a href="?lang=de&amp;step={{ $step }}">Deutsch</a>
        <a href="?lang=en&amp;step={{ $step }}">English</a>
    </div>
    <h1 class="mb-3 text-2xl font-semibold">{{ __('install.title') }}</h1>
    {!! $stepBar !!}

    @if ($running)
        {{-- N10 (22): the installation in stages – every request runs some migrations, then the content is created. --}}
        @php $percent = $progress['total'] > 0 ? (int) floor(90 * $progress['done'] / $progress['total']) : 0; @endphp
        <h2 class="mb-2 text-xl font-semibold" data-step="7">7 · {{ __('install.run.title') }}</h2>
        <div id="install-progress" data-install-progress>
            <p class="ki-warning mb-3 text-sm" data-keep-open>{{ __('install.run.keep_open') }}</p>
            <div class="ki-bar" role="progressbar" aria-label="{{ __('install.run.title') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}">
                <div id="install-bar" style="width:{{ $percent }}%"></div>
            </div>
            <p id="install-status" class="mt-2" role="status">{{ $progress['done'] < $progress['total'] ? __('install.run.migrate', ['done' => $progress['done'], 'total' => $progress['total']]) : __('install.run.content') }}</p>
            <p id="install-problem" class="ki-error mt-2 text-sm" role="alert" hidden></p>
            <form method="post" action="{{ route('install.run') }}" id="install-run" class="mt-3">
                @csrf
                <button type="submit" class="ki-btn" id="install-retry" hidden>{{ __('install.run.retry') }}</button>
                <noscript><button type="submit" class="ki-btn">{{ __('install.run.continue') }}</button><p class="ki-hint mt-2 text-sm">{{ __('install.run.noscript') }}</p></noscript>
            </form>
        </div>
        <script>
        (function () {
            var form = document.getElementById('install-run'), bar = document.getElementById('install-bar'), status = document.getElementById('install-status'),
                problem = document.getElementById('install-problem'), retry = document.getElementById('install-retry'), failures = 0;
            if (!window.fetch || !window.FormData) { retry.hidden = false; return; }
            function stop(text) { problem.textContent = text; problem.hidden = false; retry.hidden = false; }
            function next() {
                fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                    .then(function (a) {
                        var j = a.j;
                        if (j.html) { document.open(); document.write(j.html); document.close(); return; }
                        if (j.redirect) { location.href = j.redirect; return; }
                        if (!a.ok || j.error) { stop(j.error || @js(__('install.run.lost'))); return; }
                        failures = 0;
                        bar.style.width = j.percent + '%';
                        bar.parentNode.setAttribute('aria-valuenow', j.percent);
                        if (j.text) { status.textContent = j.text; }
                        setTimeout(next, j.phase === 'busy' ? 2000 : 50);
                    })
                    .catch(function () {
                        // A lost answer (e.g. a proxy that stopped the request): the next request goes on where the database is.
                        if (++failures > 5) { stop(@js(__('install.run.lost'))); return; }
                        setTimeout(next, 3000);
                    });
            }
            form.addEventListener('submit', function (e) { e.preventDefault(); problem.hidden = true; retry.hidden = true; failures = 0; next(); });
            next();
        })();
        </script>
    @else
    <h2 class="mb-2 text-xl font-semibold" data-step="{{ $step }}">{{ $step }} · {{ __('install.wizard.step'.$step) }}</h2>
    <div class="ki-explain mb-4 text-sm" data-explain>
        @foreach (explode("\n\n", __('install.wizard.explain'.$step)) as $paragraph)<p class="mb-1">{{ $paragraph }}</p>@endforeach
        <p><a href="{{ $step === 5 ? $installDocs.'#'.$mailAnchor : $docs }}" target="_blank" rel="noopener">{{ __('install.wizard.docs') }}</a></p>
    </div>

    @if ($errors->any())
        <div class="ki-error mb-4 text-sm" role="alert" data-errors>
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <form method="post" action="{{ url('/install') }}" class="space-y-4" data-install-step="{{ $step }}">
        @csrf
        {{-- The Enter key presses the first button of a form: without this one, that would be "Back". --}}
        <button type="submit" name="action" value="next" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('setup.common.next') }}</button>
        <input type="hidden" name="token" value="{{ session(\App\Support\Install\InstallToken::SESSION_KEY) }}">
        <input type="hidden" name="step" value="{{ $step }}">

        @if ($step === 4)
            {{-- N2: the check of the server, compact (the set-up script did it in step 1 and 2); open where something is missing. --}}
            <details class="ki-box text-sm" data-checks @if (! $passes || ! $innodb || $databaseTooOld) open @endif>
                <summary class="cursor-pointer {{ $passes && $innodb && ! $databaseTooOld ? '' : 'font-semibold text-red-800' }}">
                    {{ $passes && $innodb && ! $databaseTooOld ? '✓' : '✗' }}
                    {{ $server !== null ? __('install.wizard.checked', ['php' => PHP_VERSION, 'database' => $server['kind'].' '.$server['version']]) : __('install.wizard.checked_no_db', ['php' => PHP_VERSION]) }}
                    – {{ __('install.wizard.details') }}
                </summary>
                <ul class="mt-2 space-y-1">
                    @foreach ($checks as $check)
                        <li class="{{ $check['ok'] ? '' : 'font-semibold text-red-800' }}">{{ $check['ok'] ? '✓' : '✗' }} {{ $check['label'] }}</li>
                    @endforeach
                    @if ($server !== null)
                        <li>{{ __('install.wizard.database_line', ['server' => $server['kind'].' '.$server['version'], 'mariadb' => \App\Support\System\DatabaseServer::minimum('MariaDB'), 'mysql' => \App\Support\System\DatabaseServer::minimum('MySQL')]) }}</li>
                    @endif
                </ul>
            </details>
            @unless ($innodb)
                <p class="ki-error text-sm" role="alert" data-innodb-missing>{{ __('install.innodb_missing') }}</p>
            @endunless
            @if ($databaseTooOld)
                <p class="ki-error text-sm" role="alert" data-database-too-old>{{ $databaseTooOld }}</p>
            @endif
            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('install.organisation') }}</span>
                <input name="organisation" required maxlength="200" value="{{ $old('organisation', $given['organisation'] ?? '') }}" class="{{ $input }}" autofocus>
            </label>
            {{-- N11 (F37): the country says which currency is proposed; the currency stays once there are amounts. --}}
            @php $country = old('country', $country); $currency = $old('currency', $given['currency'] ?? \App\Support\Finance\Currency::ofCountry($country)); @endphp
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('admin.settings.country') }}</span>
                    <select name="country" id="country" class="{{ $input }}">
                        <option value="">–</option>
                        @foreach (\App\Support\Countries::options(app()->getLocale()) as $code => $label)<option value="{{ $code }}" @selected($country === $code)>{{ $label }}</option>@endforeach
                    </select>
                    <span class="ki-hint mt-1 block text-sm">{{ __('admin.settings.country_hint') }}</span>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('finance.currency.label') }}</span>
                    <select name="currency" id="currency" class="{{ $input }}">
                        @foreach (__('finance.currency.names') as $code => $label)<option value="{{ $code }}" @selected($currency === $code)>{{ $label }}</option>@endforeach
                    </select>
                    <span class="ki-hint mt-1 block text-sm">{{ __('finance.currency.hint') }}</span>
                </label>
            </div>
            <script>(function () { var land = document.getElementById('country'), money = document.getElementById('currency'), own = false, uses = @js(['CH' => 'CHF', 'LI' => 'CHF']);
                money.addEventListener('change', function () { own = true; }); land.addEventListener('change', function () { if (!own) { money.value = uses[land.value] || 'EUR'; } }); })();</script>
            {{-- 02e: the public address, detected from the address of this page and only to be confirmed. --}}
            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('install.public_url') }}</span>
                <input type="url" name="public_url" required maxlength="200" inputmode="url" value="{{ $old('public_url', $publicUrl) }}" data-public-url data-detect="{{ old('public_url') === null && ! $publicUrlGiven ? '1' : '0' }}" id="public_url" class="{{ $input }}">
                <span class="ki-hint mt-1 block text-sm">{{ __('install.public_url_hint') }}</span>
                <script>(function () { var f = document.getElementById('public_url'); if (f && f.dataset.detect === '1') { f.value = location.origin + location.pathname.replace(/\/install\/?$/, ''); } })();</script>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('install.locale') }}</span>
                <select name="locale" class="{{ $input }}">
                    <option value="de" @selected($old('locale', app()->getLocale()) === 'de')>Deutsch</option>
                    <option value="en" @selected($old('locale', app()->getLocale()) === 'en')>English</option>
                </select>
                <span class="ki-hint mt-1 block text-sm">{{ __('install.locale_hint') }}</span>
            </label>
        @elseif ($step === 5)
            @if ($mailGiven && old('mail') === null)
                {{-- N2: no second question – a mail server from the set-up script or the container is shown, taken or changed. --}}
                <div class="ki-box text-sm" data-mail-given>
                    <p class="font-semibold">{{ __('install.mail.given_title') }}</p>
                    <p>{{ __('install.mail.given_text', ['host' => $given['smtp_host'], 'port' => $given['smtp_port'] ?? \App\Support\Mail\MailEncryption::PORTS[\App\Support\Mail\MailEncryption::normal($given['smtp_encryption'] ?? 'tls')], 'encryption' => __('install.mail.encryptions.'.\App\Support\Mail\MailEncryption::normal($given['smtp_encryption'] ?? 'tls')), 'from' => $given['mail_from_address'] ?? '–']) }}</p>
                    <div class="mt-2 flex flex-wrap gap-3">
                        <button type="submit" name="mail" value="given" class="ki-btn">{{ __('install.mail.keep') }}</button>
                        <a href="{{ url('/install?step=5&change_mail=1') }}" class="ki-btn ki-secondary" data-mail-change>{{ __('install.mail.change') }}</a>
                    </div>
                </div>
            @else
            <fieldset class="space-y-3" data-mail>
                <legend class="sr-only">{{ __('install.wizard.step5') }}</legend>
                @foreach (['smtp' => __('install.mail.smtp'), 'later' => __('install.mail.later')] as $value => $label)
                    <label class="flex items-start gap-2 py-1">
                        <input type="radio" name="mail" value="{{ $value }}" @checked($mail['mail'] === $value) required class="mt-1" data-mail-choice>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
                <div class="space-y-3 border-l-2 border-kasmin-line pl-3" data-smtp @if ($mail['mail'] === 'later') hidden @endif>
                    <div style="display:grid;grid-template-columns:minmax(0,1fr) 6.5rem;gap:.75rem">
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.host') }}</span>
                            <input name="smtp_host" id="smtp_host" maxlength="255" autocomplete="off" placeholder="smtp.example.org" value="{{ $mail['smtp_host'] }}" class="{{ $input }}" data-mail-field>
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.port') }}</span>
                            <input name="smtp_port" id="smtp_port" inputmode="numeric" maxlength="5" value="{{ $mail['smtp_port'] }}" class="{{ $input }}" data-mail-field>
                        </label>
                    </div>
                    @if ($mailProposals !== [])
                        {{-- N10 (9): only names that resolve, each with where it comes from. --}}
                        <div class="text-sm" data-mail-suggestions>
                            <p>{{ __('install.mail.suggestions') }}</p>
                            <ul class="mt-1 space-y-1">
                                @foreach ($mailProposals as $proposal)
                                    <li><button type="button" class="ki-chip font-mono text-xs" data-suggest="{{ $proposal['host'] }}" data-port="{{ $proposal['port'] }}" data-encryption="{{ $proposal['encryption'] }}" data-local="{{ $proposal['local'] ? '1' : '0' }}">{{ $proposal['host'] }}</button>
                                        <span class="ki-hint" data-origin>– {{ $proposal['origin'] }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __('install.mail.encryption') }}</span>
                        <select name="smtp_encryption" id="smtp_encryption" class="{{ $input }}" data-mail-field>
                            @foreach (\App\Support\Mail\MailEncryption::options() as $value => $label)
                                <option value="{{ $value }}" @selected($mail['smtp_encryption'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="ki-hint mt-1 block text-sm">{{ __('install.mail.encryption_hint') }}</span>
                    </label>
                    {{-- N10 (11): a port of the other kind of TLS – a hint, no refusal. --}}
                    <p class="ki-warning text-sm" role="status" data-port-mismatch @unless (\App\Support\Mail\MailEncryption::mismatch($mail['smtp_encryption'], $mail['smtp_port'])) hidden @endunless>{{ __('install.mail.port_mismatch') }}</p>
                    <p class="ki-warning text-sm" role="alert" data-mail-warning data-own="{{ implode(' ', $ownHosts) }}" data-check="{{ route('install.mail_host') }}" @unless ($mailWarning) hidden @endunless>{{ __('install.mail.unencrypted_warning') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.username') }}</span>
                            <input name="smtp_username" id="smtp_username" maxlength="255" autocomplete="off" value="{{ $mail['smtp_username'] }}" class="{{ $input }}" data-mail-field>
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.password') }}</span>
                            <input type="password" name="smtp_password" maxlength="255" autocomplete="new-password" class="{{ $input }}" data-mail-field>
                            <span class="ki-hint mt-1 block text-sm">{{ $mailChecked ? __('install.mail.password_checked') : (session()->has('mail_problem') || session('mail_unchecked') ? __('install.mail.password_again') : (isset($given['smtp_password_given']) ? __('install.mail.password_given') : __('install.mail.password_hint'))) }}</span>
                        </label>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block">
                                <span class="mb-1 block text-sm font-medium">{{ __('install.mail.from_address') }}</span>
                                <input type="email" name="mail_from_address" id="mail_from_address" maxlength="254" value="{{ $mail['mail_from_address'] }}" class="{{ $input }}" data-sender-address data-mail-field
                                       placeholder="{{ $senderAddresses[0] ?? 'kasmin@example.org' }}">
                                <span class="ki-hint mt-1 block text-sm">{{ __('install.mail.from_address_hint') }}</span>
                            </label>
                            {{-- N10 (12): proposals from the domain of this installation, never another one; the user name when it is an address. --}}
                            <p class="mt-1 flex flex-wrap items-center gap-1 text-sm" data-sender-suggestions>
                                <span class="ki-hint">{{ __('install.mail.sender_proposals') }}</span>
                                @foreach ($senderAddresses as $address)
                                    <button type="button" class="ki-chip font-mono text-xs" data-sender="{{ $address }}">{{ $address }}</button>
                                @endforeach
                                <button type="button" class="ki-chip font-mono text-xs" data-sender-user hidden></button>
                            </p>
                        </div>
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.from_name') }}</span>
                            <input name="mail_from_name" maxlength="120" value="{{ $mail['mail_from_name'] !== '' ? $mail['mail_from_name'] : $senderName }}" class="{{ $input }}" data-sender-name data-mail-field>
                            <span class="ki-hint mt-1 block text-sm">{{ __('install.mail.from_name_default') }}</span>
                        </label>
                    </div>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __('install.mail.test_to') }}</span>
                        <input type="email" name="mail_test_to" maxlength="254" value="{{ $mail['mail_test_to'] }}" class="{{ $input }}">
                        <span class="ki-hint mt-1 block text-sm">{{ __('install.mail.test_to_hint') }}</span>
                    </label>
                </div>
                <p class="ki-hint text-sm" data-mail-later @if ($mail['mail'] !== 'later') hidden @endif>{{ __('install.mail.later_hint') }}
                    {{-- N10 (8): the guide is a link. --}}
                    <a href="{{ $installDocs }}#{{ $mailAnchor }}" target="_blank" rel="noopener" data-mail-later-docs>{{ __('install.mail.later_docs') }}</a></p>
            </fieldset>
            <script>
            (function () {
                var host = document.getElementById('smtp_host'), port = document.getElementById('smtp_port'), enc = document.getElementById('smtp_encryption');
                var user = document.getElementById('smtp_username'), from = document.getElementById('mail_from_address');
                var warning = document.querySelector('[data-mail-warning]'), mismatch = document.querySelector('[data-port-mismatch]');
                var own = (warning.dataset.own || '').split(' '), known = {}, usual = @js(\App\Support\Mail\MailEncryption::PORTS);
                // N10 (11): the usual port follows the encryption as long as the port was not changed by hand.
                var portByHand = port.value !== '' && String(usual[enc.value]) !== port.value;
                function name() { return (host.value || '').trim().toLowerCase().replace(/^\[|\]$/g, '').replace(/\.$/, ''); }
                function warn() {
                    var h = name();
                    if (enc.value !== 'none' || h === '' || own.indexOf(h) >= 0 || h.indexOf('127.') === 0) { warning.hidden = true; return; }
                    if (known[h] !== undefined) { warning.hidden = known[h]; return; }
                    // N10 (10): a name typed in is this server when it resolves to an address of this server – asked once per name.
                    fetch(warning.dataset.check + '?host=' + encodeURIComponent(h), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                        .then(function (r) { return r.json(); }).then(function (j) { known[h] = j.local === true; if (name() === h) { warning.hidden = known[h]; } })
                        .catch(function () { warning.hidden = false; });
                }
                function pair() {
                    var p = parseInt(port.value, 10);
                    mismatch.hidden = !((enc.value === 'ssl' && (p === 25 || p === 587)) || (enc.value === 'tls' && p === 465));
                }
                function changed() { document.dispatchEvent(new Event('mail-changed')); } // the result next to the buttons (below)
                document.querySelectorAll('[data-mail-field]').forEach(function (f) { f.addEventListener('input', changed); f.addEventListener('change', changed); });
                document.querySelectorAll('[data-suggest]').forEach(function (b) { b.addEventListener('click', function () {
                    host.value = b.dataset.suggest;
                    if (b.dataset.local === '1') { known[name()] = true; }
                    if (!portByHand) { enc.value = b.dataset.encryption; port.value = b.dataset.port; }
                    changed(); warn(); pair(); host.focus();
                }); });
                function sender(b) { b.addEventListener('click', function () { from.value = b.dataset.sender; changed(); from.focus(); }); }
                document.querySelectorAll('[data-sender]').forEach(sender);
                var userChip = document.querySelector('[data-sender-user]');
                function userProposal() { var u = (user.value || '').trim(); userChip.hidden = !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(u); userChip.textContent = u; userChip.dataset.sender = u; }
                sender(userChip); user.addEventListener('input', userProposal); userProposal();
                port.addEventListener('input', function () { portByHand = port.value !== ''; pair(); });
                enc.addEventListener('change', function () { if (!portByHand) { port.value = usual[enc.value]; changed(); } warn(); pair(); });
                host.addEventListener('change', warn); host.addEventListener('input', function () { warning.hidden = true; });
                document.querySelectorAll('[data-mail-choice]').forEach(function (r) { r.addEventListener('change', function () {
                    var later = document.querySelector('[data-mail-choice][value=later]').checked;
                    document.querySelector('[data-smtp]').hidden = later; document.querySelector('[data-mail-later]').hidden = !later;
                    changed();
                }); });
            })();
            </script>
            @endif
        @elseif ($step === 6)
            {{-- N2: asked once – the first person with administration rights, with name and e-mail address. --}}
            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('install.admin_name') }}</span>
                <input name="admin_name" required maxlength="200" value="{{ $old('admin_name', $given['admin_name'] ?? '') }}" class="{{ $input }}" autofocus>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('install.admin_email') }}</span>
                <input type="email" name="admin_email" required maxlength="254" value="{{ $old('admin_email', $given['admin_email'] ?? '') }}" class="{{ $input }}">
            </label>
        @else
            @php
                $children = (bool) old('children', ($data['template'] ?? $given['template'] ?? 'club') === 'camp');
                $accounting = $old('accounting', $given['accounting'] ?? 'no');
            @endphp
            {{-- N10 (17, 18): the base for adults first (what is always there), then "With children" with what it adds. --}}
            <fieldset data-defaults>
                <legend class="mb-1 text-sm font-semibold">{{ __('install.defaults') }}</legend>
                <p class="ki-hint mb-2 text-sm" data-always>{{ __('install.wizard.always') }}</p>
                @foreach (['yes' => [__('install.defaults_yes'), __('install.wizard.defaults_base')], 'none' => [__('install.defaults_none'), __('install.wizard.defaults_none_hint')]] as $value => [$label, $hint])
                    <label class="flex items-start gap-2 py-1">
                        <input type="radio" name="defaults" value="{{ $value }}" @checked($old('defaults', $given['defaults'] ?? 'yes') === $value) required class="mt-1">
                        <span><span class="font-medium">{{ $label }}</span><br><span class="ki-hint text-sm">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            <fieldset data-children>
                <legend class="mb-1 text-sm font-semibold">{{ __('install.wizard.children_title') }}</legend>
                <label class="flex items-start gap-2 py-1">
                    <input type="checkbox" name="children" value="1" @checked($children) class="mt-1" data-children-choice>
                    <span><span class="font-medium">{{ __('install.wizard.with_children') }}</span><br><span class="ki-hint text-sm">{{ __('install.wizard.children_hint') }}</span></span>
                </label>
            </fieldset>
            <fieldset data-accounting>
                <legend class="mb-1 text-sm font-semibold">{{ __('install.accounting') }}</legend>
                <p class="ki-hint mb-2 text-sm">{{ __('install.accounting_hint') }}</p>
                {{-- N2: "No, invoices only" first and chosen; budgets, cost centres and funds only open under "Yes". --}}
                @foreach (['no' => __('install.accounting_no'), 'yes' => __('install.accounting_yes')] as $value => $label)
                    <label class="flex items-center gap-2 py-1">
                        <input type="radio" name="accounting" value="{{ $value }}" @checked($accounting === $value) required data-accounting-choice>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
                <div class="ml-6 mt-1 border-l-2 border-kasmin-line pl-3" data-accounting-parts @if ($accounting !== 'yes') hidden @endif>
                    <p class="ki-hint mb-1 text-sm">{{ __('install.wizard.accounting_parts') }}</p>
                    @foreach (['budgets', 'cost_centers', 'funds'] as $part)
                        <label class="flex items-start gap-2 py-1">
                            <input type="checkbox" name="{{ $part }}" value="1" @checked($old($part, $given[$part] ?? '')) class="mt-1">
                            <span><span class="font-medium">{{ __('install.parts.'.$part) }}</span><br><span class="ki-hint text-sm">{{ __('install.parts_hint.'.$part) }}</span></span>
                        </label>
                    @endforeach
                </div>
                <noscript><style>[data-accounting-parts] { display: block !important; }</style></noscript>
            </fieldset>
            {{-- 96A: the prefix of the tables; 83A: what the database holds already. N10 (20): a prefix the set-up script chose is not shown again. --}}
            @php $showPrefix = $prefixUsed && ($prefixChoosable || ! $prefixFromSetup); @endphp
            @if ($showPrefix || $tables['foreign'] !== [] || $tables['conflicting'] !== [] || $tables['installations'] !== [])
                <fieldset class="ki-box" data-database>
                    <legend class="px-1 text-sm font-semibold">{{ __('install.database') }}</legend>
                    @if ($prefixUsed && $prefixChoosable)
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.prefix.label') }}</span>
                            <input name="db_prefix" maxlength="{{ \App\Support\Schema\Tables::MAX_PREFIX }}" pattern="[a-z_][a-z0-9_]*" autocomplete="off" value="{{ $old('db_prefix', $prefix) }}" class="{{ $input }}" data-db-prefix>
                            <span class="ki-hint mt-1 block text-sm">{{ __('install.prefix.hint') }}</span>
                        </label>
                    @elseif ($showPrefix)
                        <p class="text-sm" data-db-prefix-given><span class="font-medium">{{ __('install.prefix.label') }}:</span> <code>{{ $prefix === '' ? __('install.prefix.none') : $prefix }}</code><br><span class="ki-hint">{{ __('install.prefix.given_'.$prefixSource) }}</span></p>
                    @endif
                    @if ($tables['conflicting'] !== [])
                        <p class="ki-error mt-2 text-sm" role="alert" data-tables-conflicting>{{ __('install.tables.conflicting', ['count' => count($tables['conflicting']), 'tables' => \App\Http\Controllers\InstallController::names($tables['conflicting']), 'prefix' => $prefix === '' ? __('install.prefix.none') : $prefix]) }}</p>
                    @endif
                    @if ($tables['installations'] !== [])
                        <p class="ki-warning mt-2 text-sm" data-tables-installations>{{ __('install.tables.installations', ['prefixes' => implode(', ', array_map(fn ($p) => $p === '' ? __('install.prefix.none') : $p, $tables['installations']))]) }}</p>
                    @endif
                    @if ($tables['foreign'] !== [])
                        <p class="ki-warning mt-2 text-sm" role="status" data-tables-foreign>
                            {{ __('install.tables.foreign', ['count' => count($tables['foreign']), 'tables' => \App\Http\Controllers\InstallController::names($tables['foreign'])]) }}
                            @if ($prefixUsed){{ $prefix === '' ? __('install.tables.recommend', ['prefix' => \App\Support\Schema\Tables::PROPOSED_PREFIX]) : __('install.tables.left_alone', ['prefix' => $prefix]) }}@endif
                        </p>
                    @endif
                </fieldset>
            @endif
            @if ($disclaimerDone)
                {{-- N10 (21): confirmed in step 1 of the set-up script – not asked again, only noted. --}}
                <p class="ki-hint text-sm" data-disclaimer-done>✓ {{ $disclaimerAt !== null ? __('install.wizard.disclaimer_done_at', ['date' => \Illuminate\Support\Carbon::createFromTimestamp($disclaimerAt)->format(app()->getLocale() === 'de' ? 'd.m.Y' : 'j M Y')]) : __('install.wizard.disclaimer_done') }}</p>
            @else
                <fieldset class="ki-box" data-disclaimer>
                    <legend class="px-1 text-sm font-semibold">{{ __('system.disclaimer.title') }}</legend>
                    <p class="ki-hint mb-2 text-sm">{{ __('install.disclaimer_hint') }}</p>
                    <p class="mb-3 text-sm">{{ \App\Support\System\Disclaimer::text() }}</p>
                    <label class="flex items-start gap-2 text-sm font-medium">
                        <input type="checkbox" name="disclaimer" value="1" required @checked(old('disclaimer')) class="mt-1">
                        <span>{{ __('system.disclaimer.accept') }}</span>
                    </label>
                </fieldset>
            @endif
            <p class="ki-hint text-sm" data-install-duration>{{ __('install.run.hint') }}</p>
            <script>
            (function () {
                document.querySelectorAll('[data-accounting-choice]').forEach(function (r) { r.addEventListener('change', function () { document.querySelector('[data-accounting-parts]').hidden = document.querySelector('[data-accounting-choice][value=yes]').checked === false; }); });
            })();
            </script>
        @endif

        @php $mailStep = $step === 5 && ! ($mailGiven && old('mail') === null); @endphp
        @if ($mailStep)
            {{-- N11 (26, 27): one result, right above the buttons: of "Check", or that nothing was checked yet. --}}
            <div id="mail-result" tabindex="-1" data-mail-result @if ($mail['mail'] === 'later') hidden @endif>
                @if (session('mail_problem'))
                    <div class="ki-error text-sm" role="alert" data-mail-problem>
                        <p>{{ session('mail_problem')['message'] }}</p>
                        <details class="mt-1"><summary class="cursor-pointer">{{ __('mail.technical_details') }}</summary><p class="mt-1 font-mono text-xs" style="overflow-wrap:anywhere">{{ session('mail_problem')['details'] }}</p></details>
                    </div>
                @elseif (session('mail_unchecked'))
                    <div class="ki-warning text-sm" role="alert" data-mail-unchecked>
                        <p>{{ __('install.mail.unchecked_warning') }}</p>
                        <button type="submit" name="action" value="next_unchecked" class="ki-btn ki-secondary mt-2">{{ __('install.mail.continue_unchecked') }}</button>
                    </div>
                @elseif ($mailChecked)
                    <p class="ki-ok text-sm" role="status" data-mail-checked>✓ {{ session('mail_check') ?? __('install.mail.checked_kept') }}</p>
                @endif
            </div>
        @endif

        <div class="flex flex-wrap justify-between gap-3 pt-2">
            @if ($step > 4)
                <button type="submit" name="action" value="back" formnovalidate class="ki-btn ki-secondary" data-back>← {{ __('setup.common.back') }}</button>
            @else
                <span></span>
            @endif
            @if ($step !== 5 || $mailStep)
                <span class="flex flex-wrap gap-3">
                    @if ($mailStep)
                        {{-- N10 (13): "Check" is the green button until the check worked; then "Continue". --}}
                        <button type="submit" name="action" value="check" class="ki-btn {{ $mailChecked ? 'ki-secondary' : '' }}" data-check-mail @if ($mail['mail'] === 'later') hidden @endif>{{ __('install.mail.check') }}</button>
                    @endif
                    <button type="submit" name="action" value="next" @disabled($step === 7 && ! $passes) class="ki-btn {{ $step === 5 && ! $mailChecked && $mail['mail'] !== 'later' ? 'ki-secondary' : '' }}" data-next>
                        {{ $step === 7 ? __('install.wizard.install') : __('setup.common.next') }}
                    </button>
                </span>
            @endif
        </div>
        @if ($mailStep)
            @include('install.mail-check')
        @endif
    </form>
    @endif
    </div>
@endsection
