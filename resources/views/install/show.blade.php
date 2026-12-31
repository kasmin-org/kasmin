@extends('layouts.plain')

@section('title', __('install.title'))
{{-- As wide as the set-up script (42rem), on a neutral background with dark text. --}}
@section('width', 'max-w-2xl')
@section('body_class', 'bg-kasmin-page text-kasmin-text')
@section('card', 'ring-kasmin-line')

@section('content')
    @php
        $input = 'ki-input';
        $old = fn (string $key, mixed $default = null) => old($key, $data[$key] ?? $default);
        $docs = \App\Support\System\Docs::url('installation/web-hosting').($step === 6 ? '#'.(app()->getLocale() === 'de' ? '6-den-e-mail-versand-einrichten' : '6-set-up-sending-e-mails') : '');
    @endphp
    {{-- The bar of the steps brings its styles (ks_step_bar_css()), the palette and its contrast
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
        .ki-lang { background: none; border: 0; padding: .25rem; min-height: 1.75rem; color: var(--ks-link); font: inherit; text-decoration: underline; text-underline-offset: .15em; cursor: pointer; }
        .ki-lang[aria-current] { font-weight: 600; text-decoration: none; }
        .ki-field-error { color: var(--ks-error-text); font-weight: 600; margin-top: .25rem; }
        .ki-input[aria-invalid] { border-color: var(--ks-error-edge); box-shadow: 0 0 0 1px var(--ks-error-edge); }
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
    @unless ($running)
        {{-- The Enter key presses the first button of a form: without this one, that would be "Back" or another language. --}}
        <button type="submit" form="install-form" name="action" value="{{ $step === 6 && ! $mailStep->proved() && ! $mailStep->codeOpen() ? 'send' : 'next' }}" data-enter @if ($step === 6) formnovalidate @endif class="sr-only" tabindex="-1" aria-hidden="true">{{ __('setup.common.next') }}</button>
    @endunless
    <div class="mb-4 flex justify-end gap-3 text-sm">
        {{-- Buttons of the form, so that nothing that was typed gets lost. --}}
        @foreach (['de' => 'Deutsch', 'en' => 'English'] as $code => $language)
            @if ($running)<a href="?lang={{ $code }}" lang="{{ $code }}">{{ $language }}</a>@else<button type="submit" form="install-form" name="action" value="lang-{{ $code }}" formnovalidate lang="{{ $code }}" class="ki-lang" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $language }}</button>@endif
        @endforeach
    </div>
    <h1 class="mb-3 text-2xl font-semibold">{{ __('install.title') }}</h1>
    {!! $stepBar !!}

    @if ($running)
        {{-- The installation in stages – every request runs some migrations, then the content is created. --}}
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
        <p><a href="{{ $docs }}" target="_blank" rel="noopener">{{ __('install.wizard.docs') }}</a></p>
    </div>

    @if (session('install_ended'))<p class="ki-warning mb-4 text-sm" role="status" data-session-ended>{{ __('install.wizard.ended') }}</p>@endif
    @if ($step === 5 && $errors->any())
        <div class="ki-error mb-4 text-sm" role="alert" data-errors><p>{{ __('install.mail.fields') }}</p></div>
    @elseif ($errors->any())
        <div class="ki-error mb-4 text-sm" role="alert" data-errors>
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <form method="post" action="{{ url('/install') }}" class="space-y-4" id="install-form" data-install-step="{{ $step }}">
        @csrf
        <input type="hidden" name="token" value="{{ session(\App\Support\Install\InstallToken::SESSION_KEY) }}">
        <input type="hidden" name="step" value="{{ $step }}">

        @if ($step === 4)
            {{-- The check of the server, compact (the set-up script did it in step 1 and 2); open where something is missing. --}}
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
            {{-- The country says which currency is proposed; the currency stays once there are amounts. --}}
            @php $country = old('country', $country); $currency = $old('currency', $given['currency'] ?? \App\Support\Finance\Currency::ofCountry($country)); @endphp
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="space-y-3">
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __('admin.settings.country') }}</span>
                        @include('public.country-select', ['selected' => $country, 'empty' => '–', 'class' => $input, 'id' => 'country'])
                        <span class="ki-hint mt-1 block text-sm">{{ __('admin.settings.country_hint') }}</span>
                    </label>
                    {{-- Only where Kasmin has the postal codes of the country; it is on unless somebody unticks it. --}}
                    @php $places = array_keys(\App\Support\Places\Places::countries()); @endphp
                    <div id="places-offer" @if (! in_array($country, $places, true)) hidden @endif>
                        <input type="hidden" name="place_directory" value="0">
                        <label class="flex items-start gap-2 ">
                            <input type="checkbox" name="place_directory" value="1" @checked((bool) $old('place_directory', true)) class="mt-1" aria-describedby="places-hint">
                            <span class="font-medium">{{ __('places.use') }}</span>
                        </label>
                        <p id="places-hint" class="ki-hint text-sm">{{ __('places.install_hint') }}</p>
                    </div>
                </div>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('finance.currency.label') }}</span>
                    <select name="currency" id="currency" class="{{ $input }}">
                        @foreach (__('finance.currency.names') as $code => $label)<option value="{{ $code }}" @selected($currency === $code)>{{ $label }}</option>@endforeach
                    </select>
                    <span class="ki-hint mt-1 block text-sm">{{ __('finance.currency.hint') }}</span>
                </label>
            </div>
            <script>(function () { var land = document.getElementById('country'), offer = document.getElementById('places-offer'), known = @js($places);
                function show() { offer.hidden = known.indexOf(land.value) < 0; }
                land.addEventListener('change', show); window.addEventListener('pageshow', show); })();</script>
            <script>(function () { var land = document.getElementById('country'), money = document.getElementById('currency'), uses = @js(['CH' => 'CHF', 'LI' => 'CHF']);
                var own = money.value !== (uses[land.value] || 'EUR'); // another currency was chosen before, or given
                money.addEventListener('change', function () { own = true; }); land.addEventListener('change', function () { if (!own) { money.value = uses[land.value] || 'EUR'; } }); })();</script>
            {{-- The public address, detected from the address of this page and only to be confirmed. --}}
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
            {{-- Asked once – the first person with administration rights, with name and e-mail address. --}}
            <div class="grid gap-3 sm:grid-cols-2">
                <x-install.field name="admin_first_name" :label="__('install.admin_first_name')" :value="$old('admin_first_name', $given['admin_first_name'] ?? '')" :error="$errors->first('admin_first_name') ?: null" required maxlength="100" autocomplete="given-name" autofocus />
                <x-install.field name="admin_last_name" :label="__('install.admin_last_name')" :value="$old('admin_last_name', $given['admin_last_name'] ?? '')" :error="$errors->first('admin_last_name') ?: null" required maxlength="100" autocomplete="family-name" />
            </div>
            <x-install.field type="email" name="admin_email" :label="__('install.admin_email')" :value="$old('admin_email', $given['admin_email'] ?? '')" :error="$errors->first('admin_email') ?: null" required maxlength="254" autocomplete="email" />
        @elseif ($step === 6)
            @include('install.mail')
        @else
            @php
                $accounting = $old('accounting', $given['accounting'] ?? 'no');
            @endphp
            {{-- One question – each answer brings everything of the one before it. --}}
            <fieldset data-templates>
                <legend class="mb-1 text-sm font-semibold">{{ __('install.templates.title') }}</legend>
                <p class="ki-hint mb-2 text-sm">{{ __('install.templates.hint') }}</p>
                @foreach (['club', 'children', 'camp', 'none'] as $value)
                    <label class="flex items-start gap-2 py-1">
                        <input type="radio" name="template" value="{{ $value }}" @checked($old('template', $given['template'] ?? 'club') === $value) required class="mt-1">
                        <span><span class="font-medium">{{ __('install.templates.'.$value) }}</span><br><span class="ki-hint text-sm">{{ __('install.templates.'.$value.'_hint') }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            <fieldset data-accounting>
                <legend class="mb-1 text-sm font-semibold">{{ __('install.accounting') }}</legend>
                <p class="ki-hint mb-2 text-sm">{{ __('install.accounting_hint') }}</p>
                {{-- "No, invoices only" first and chosen; budgets, cost centres and funds are switched on later in the settings. --}}
                @foreach (['no' => __('install.accounting_no'), 'yes' => __('install.accounting_yes')] as $value => $label)
                    <label class="flex items-center gap-2 py-1">
                        <input type="radio" name="accounting" value="{{ $value }}" @checked($accounting === $value) required data-accounting-choice>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </fieldset>
            {{-- The prefix of the tables; What the database holds already. A prefix the set-up script chose is not shown again. --}}
            @php $showPrefix = $prefixUsed && ($prefixChoosable || ! $prefixFromSetup); @endphp
            @if ($showPrefix || $tables['foreign'] !== [] || $tables['conflicting'] !== [] || $tables['installations'] !== [])
                <fieldset class="ki-box" data-database>
                    <legend class="px-1 text-sm font-semibold">{{ __('install.database') }}</legend>
                    @if ($prefixUsed && $prefixChoosable)
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.prefix.label') }}</span>
                            <input name="db_prefix" maxlength="{{ \App\Support\Schema\Tables::MAX_PREFIX }}" pattern="[a-z_][a-z0-9_]*" data-message="{{ __('install.prefix.invalid', ['max' => \App\Support\Schema\Tables::MAX_PREFIX]) }}" autocomplete="off" value="{{ $old('db_prefix', $prefix) }}" class="{{ $input }}" data-db-prefix>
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
                {{-- Confirmed in step 1 of the set-up script – not asked again, only noted. --}}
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
        @endif

        @if ($step !== 6)
            <div class="flex flex-wrap justify-between gap-3 pt-2">
                @if ($step > 4)
                    <button type="submit" name="action" value="back" formnovalidate class="ki-btn ki-secondary" data-back>← {{ __('setup.common.back') }}</button>
                @else
                    <span></span>
                @endif
                <button type="submit" name="action" value="next" @disabled($step === 7 && ! $passes) class="ki-btn" data-next>{{ $step === 7 ? __('install.wizard.install') : __('setup.common.next') }}</button>
            </div>
        @endif
    </form>
    @endif
    </div>
@endsection
