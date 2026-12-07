@extends('layouts.plain')

@section('title', __('install.title'))

@section('content')
    @php
        $input = 'w-full rounded-lg border border-kasmin-200 px-3 py-2';
        $old = fn (string $key, mixed $default = null) => old($key, $data[$key] ?? $default);
        $docs = \App\Support\System\Docs::url('getting-started/web-hosting');
    @endphp
    {{-- N2: the bar of the steps over the set-up script (1–3) and this installer (4–7), the same as in kasmin-setup.php. --}}
    <style>
        .steps { display: flex; list-style: none; padding: 0; margin: 0 0 1.25rem; gap: .25rem; overflow-x: auto; }
        .steps li { flex: 1 1 0; min-width: 2.2rem; text-align: center; font-size: .75rem; }
        .steps .l { display: block; overflow-wrap: anywhere; hyphens: auto; line-height: 1.2; margin-top: .15rem; }
        .steps li > * { display: block; padding: .4rem .2rem; border-radius: .5rem; color: #8aa88d; text-decoration: none; border-bottom: 3px solid #e3f4e4; }
        .steps li.done > * { color: #14501C; border-bottom-color: #1DA029; }
        .steps li.current > * { color: #14501C; font-weight: 700; border-bottom-color: #14501C; background: #e3f4e4; }
        .steps .n { display: inline-block; width: 1.4rem; height: 1.4rem; line-height: 1.4rem; border-radius: 50%; background: #e3f4e4; font-weight: 700; }
        .steps li.current .n, .steps li.done .n { background: #1DA029; color: #fff; }
        @media (max-width: 40rem) { .steps .l { display: none; } .steps li.current .l { display: block; } }
        .install-warning { background: #fef3c7; color: #78350f; }
        [hidden] { display: none !important; }
    </style>
    <div class="mb-4 flex justify-end gap-3 text-sm">
        <a href="?lang=de&amp;step={{ $step }}" class="underline">Deutsch</a>
        <a href="?lang=en&amp;step={{ $step }}" class="underline">English</a>
    </div>
    <h1 class="mb-3 text-2xl font-semibold">{{ __('install.title') }}</h1>
    {!! $stepBar !!}

    <h2 class="mb-2 text-xl font-semibold" data-step="{{ $step }}">{{ $step }} · {{ __('install.wizard.step'.$step) }}</h2>
    <div class="mb-4 rounded-lg bg-kasmin-50 p-3 text-sm text-kasmin-800" data-explain>
        @foreach (explode("\n\n", __('install.wizard.explain'.$step)) as $paragraph)<p class="mb-1">{{ $paragraph }}</p>@endforeach
        <p><a class="underline" href="{{ $docs }}" target="_blank" rel="noopener">{{ __('install.wizard.docs') }}</a></p>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-errors>
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <form method="post" action="{{ url('/install') }}" class="space-y-4" data-install-step="{{ $step }}">
        @csrf
        <input type="hidden" name="token" value="{{ session(\App\Support\Install\InstallToken::SESSION_KEY) }}">
        <input type="hidden" name="step" value="{{ $step }}">

        @if ($step === 4)
            {{-- N2: the check of the server, compact (the set-up script did it in step 1 and 2); open where something is missing. --}}
            <details class="rounded-lg border border-kasmin-200 p-3 text-sm" data-checks @if (! $passes || ! $innodb || $databaseTooOld) open @endif>
                <summary class="cursor-pointer {{ $passes && $innodb && ! $databaseTooOld ? '' : 'font-semibold text-red-700' }}">
                    {{ $passes && $innodb && ! $databaseTooOld ? '✓' : '✗' }}
                    {{ $server !== null ? __('install.wizard.checked', ['php' => PHP_VERSION, 'database' => $server['kind'].' '.$server['version']]) : __('install.wizard.checked_no_db', ['php' => PHP_VERSION]) }}
                    – {{ __('install.wizard.details') }}
                </summary>
                <ul class="mt-2 space-y-1">
                    @foreach ($checks as $check)
                        <li class="{{ $check['ok'] ? 'text-kasmin-700' : 'font-semibold text-red-700' }}">{{ $check['ok'] ? '✓' : '✗' }} {{ $check['label'] }}</li>
                    @endforeach
                    @if ($server !== null)
                        <li class="text-kasmin-700">{{ __('install.wizard.database_line', ['server' => $server['kind'].' '.$server['version'], 'mariadb' => \App\Support\System\DatabaseServer::minimum('MariaDB'), 'mysql' => \App\Support\System\DatabaseServer::minimum('MySQL')]) }}</li>
                    @endif
                </ul>
            </details>
            @unless ($innodb)
                <p class="rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-innodb-missing>{{ __('install.innodb_missing') }}</p>
            @endunless
            @if ($databaseTooOld)
                <p class="rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-database-too-old>{{ $databaseTooOld }}</p>
            @endif
            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('install.organisation') }}</span>
                <input name="organisation" required maxlength="200" value="{{ $old('organisation', $given['organisation'] ?? '') }}" class="{{ $input }}" autofocus>
            </label>
            {{-- 02e: the public address, detected from the address of this page and only to be confirmed. --}}
            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('install.public_url') }}</span>
                <input type="url" name="public_url" required maxlength="200" inputmode="url" value="{{ $old('public_url', $publicUrl) }}" data-public-url data-detect="{{ old('public_url') === null && ! $publicUrlGiven ? '1' : '0' }}" id="public_url" class="{{ $input }}">
                <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.public_url_hint') }}</span>
                <script>(function () { var f = document.getElementById('public_url'); if (f && f.dataset.detect === '1') { f.value = location.origin + location.pathname.replace(/\/install\/?$/, ''); } })();</script>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium">{{ __('install.locale') }}</span>
                <select name="locale" class="{{ $input }}">
                    <option value="de" @selected($old('locale', app()->getLocale()) === 'de')>Deutsch</option>
                    <option value="en" @selected($old('locale', app()->getLocale()) === 'en')>English</option>
                </select>
                <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.locale_hint') }}</span>
            </label>
        @elseif ($step === 5)
            @php $mail = old('mail', $data['mail'] ?? $given['mail'] ?? 'smtp'); $encryption = old('smtp_encryption', $given['smtp_encryption'] ?? 'ssl'); @endphp
            @error('mail')<p class="rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-mail-error>{{ $message }}</p>@enderror
            @if ($mailGiven && old('mail') === null)
                {{-- N2: no second question – a mail server from the set-up script or the container is shown, taken or changed. --}}
                <div class="rounded-lg border border-kasmin-200 p-3 text-sm" data-mail-given>
                    <p class="font-semibold">{{ __('install.mail.given_title') }}</p>
                    <p>{{ __('install.mail.given_text', ['host' => $given['smtp_host'], 'port' => $given['smtp_port'] ?? \App\Support\Mail\MailEncryption::PORTS[\App\Support\Mail\MailEncryption::normal($given['smtp_encryption'] ?? 'ssl')], 'encryption' => __('install.mail.encryptions.'.\App\Support\Mail\MailEncryption::normal($given['smtp_encryption'] ?? 'ssl')), 'from' => $given['mail_from_address'] ?? '–']) }}</p>
                    <div class="mt-2 flex flex-wrap gap-3">
                        <button type="submit" name="mail" value="given" class="rounded-lg bg-kasmin-600 px-4 py-2 font-semibold text-white">{{ __('install.mail.keep') }}</button>
                        <a href="{{ url('/install?step=5&change_mail=1') }}" class="rounded-lg border border-kasmin-200 px-4 py-2" data-mail-change>{{ __('install.mail.change') }}</a>
                    </div>
                </div>
            @else
            <fieldset class="space-y-3" data-mail>
                @foreach (['smtp' => __('install.mail.smtp'), 'later' => __('install.mail.later')] as $value => $label)
                    <label class="flex items-start gap-2 py-1">
                        <input type="radio" name="mail" value="{{ $value }}" @checked($mail === $value) required class="mt-1" data-mail-choice>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
                <div class="space-y-3 border-l-2 border-kasmin-100 pl-3" data-smtp @if ($mail === 'later') hidden @endif>
                    <div style="display:grid;grid-template-columns:minmax(0,1fr) 6.5rem;gap:.75rem">
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.host') }}</span>
                            <input name="smtp_host" id="smtp_host" maxlength="255" autocomplete="off" placeholder="{{ $mailHosts[0] ?? 'smtp.example.org' }}" value="{{ old('smtp_host', $given['smtp_host'] ?? '') }}" class="{{ $input }}">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.port') }}</span>
                            <input name="smtp_port" id="smtp_port" inputmode="numeric" maxlength="5" value="{{ old('smtp_port', $given['smtp_port'] ?? \App\Support\Mail\MailEncryption::DEFAULT_PORT) }}" class="{{ $input }}">
                        </label>
                    </div>
                    @if ($mailHosts !== [])
                        <p class="text-sm" data-mail-suggestions>{{ __('install.mail.suggestions') }}
                            @foreach ($mailHosts as $host)
                                <button type="button" class="ml-1 rounded border border-kasmin-200 px-2 py-0.5 font-mono text-xs" data-suggest="{{ $host }}">{{ $host }}</button>
                            @endforeach
                        </p>
                    @endif
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __('install.mail.encryption') }}</span>
                        <select name="smtp_encryption" id="smtp_encryption" class="{{ $input }}">
                            @foreach (\App\Support\Mail\MailEncryption::options() as $value => $label)
                                <option value="{{ $value }}" @selected($encryption === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.mail.encryption_hint') }}</span>
                    </label>
                    <p class="install-warning rounded-lg p-3 text-sm" role="alert" data-mail-warning data-own="{{ implode(' ', $ownHosts) }}" @unless (\App\Support\Install\MailSuggestions::warn($encryption, (string) old('smtp_host', $given['smtp_host'] ?? ''), $publicUrl, $ownHosts)) hidden @endunless>{{ __('install.mail.unencrypted_warning') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.username') }}</span>
                            <input name="smtp_username" maxlength="255" autocomplete="off" value="{{ old('smtp_username', $given['smtp_username'] ?? '') }}" class="{{ $input }}">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.password') }}</span>
                            <input type="password" name="smtp_password" maxlength="255" autocomplete="new-password" class="{{ $input }}">
                            <span class="mt-1 block text-sm text-kasmin-700">{{ isset($given['smtp_password_given']) ? __('install.mail.password_given') : __('install.mail.password_hint') }}</span>
                        </label>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.from_address') }}</span>
                            <input type="email" name="mail_from_address" maxlength="254" value="{{ old('mail_from_address', $given['mail_from_address'] ?? $senderAddress) }}" class="{{ $input }}" data-sender-address>
                            <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.mail.from_address_hint') }}</span>
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.mail.from_name') }}</span>
                            <input name="mail_from_name" maxlength="120" value="{{ old('mail_from_name', $given['mail_from_name'] ?? $senderName) }}" class="{{ $input }}" data-sender-name>
                            <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.mail.from_name_default') }}</span>
                        </label>
                    </div>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __('install.mail.test_to') }}</span>
                        <input type="email" name="mail_test_to" maxlength="254" value="{{ old('mail_test_to', $data['mail_test_to'] ?? '') }}" class="{{ $input }}">
                        <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.mail.test_to_hint') }}</span>
                    </label>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="mail_skip_test" value="1" @checked(old('mail_skip_test')) class="mt-1">
                        <span>{{ __('install.mail.skip_test') }}</span>
                    </label>
                </div>
                <p class="text-sm text-kasmin-700" data-mail-later @if ($mail !== 'later') hidden @endif>{{ __('install.mail.later_hint') }}</p>
            </fieldset>
            <script>
            (function () {
                var host = document.getElementById('smtp_host'), port = document.getElementById('smtp_port'), enc = document.getElementById('smtp_encryption');
                var warning = document.querySelector('[data-mail-warning]'), own = (warning ? warning.dataset.own : '').split(' ');
                function warn() {
                    var h = (host.value || '').trim().toLowerCase().replace(/^\[|\]$/g, '').replace(/\.$/, '');
                    warning.hidden = !(enc.value === 'none' && h !== '' && own.indexOf(h) < 0 && h.indexOf('127.') !== 0);
                }
                document.querySelectorAll('[data-suggest]').forEach(function (b) { b.addEventListener('click', function () { host.value = b.dataset.suggest; warn(); host.focus(); }); });
                // The usual port of the encryption, as long as the field holds one of the usual ports.
                enc.addEventListener('change', function () { var usual = { ssl: '465', tls: '25', none: '25' }; if (['', '25', '465', '587'].indexOf(port.value) >= 0) { port.value = usual[enc.value]; } warn(); });
                host.addEventListener('input', warn);
                document.querySelectorAll('[data-mail-choice]').forEach(function (r) { r.addEventListener('change', function () {
                    var later = document.querySelector('[data-mail-choice][value=later]').checked;
                    document.querySelector('[data-smtp]').hidden = later; document.querySelector('[data-mail-later]').hidden = !later;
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
            @php $template = $old('template', $given['template'] ?? 'camp'); $accounting = $old('accounting', $given['accounting'] ?? 'no'); @endphp
            <fieldset data-template>
                <legend class="mb-1 text-sm font-medium">{{ __('install.template') }}</legend>
                @foreach (['camp' => __('install.wizard.with_children'), 'club' => __('install.wizard.without_children')] as $value => $label)
                    <label class="flex items-start gap-2 py-1">
                        <input type="radio" name="template" value="{{ $value }}" @checked($template === $value) required class="mt-1" data-template-choice>
                        <span><span class="font-medium">{{ $label }}</span><br><span class="text-sm text-kasmin-700">{{ __('install.templates_hint.'.$value) }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            <fieldset>
                <legend class="mb-1 text-sm font-medium">{{ __('install.defaults') }}</legend>
                {{-- N2: without children there is no safety sheet in the standard content. --}}
                <p class="mb-2 text-sm text-kasmin-700" data-defaults-hint="camp" @if ($template !== 'camp') hidden @endif>{{ __('install.wizard.defaults_camp') }}</p>
                <p class="mb-2 text-sm text-kasmin-700" data-defaults-hint="club" @if ($template !== 'club') hidden @endif>{{ __('install.wizard.defaults_club') }}</p>
                @foreach (['yes' => __('install.defaults_yes'), 'none' => __('install.defaults_none')] as $value => $label)
                    <label class="flex items-center gap-2 py-1">
                        <input type="radio" name="defaults" value="{{ $value }}" @checked($old('defaults', $given['defaults'] ?? 'yes') === $value) required>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </fieldset>
            <fieldset data-accounting>
                <legend class="mb-1 text-sm font-medium">{{ __('install.accounting') }}</legend>
                <p class="mb-2 text-sm text-kasmin-700">{{ __('install.accounting_hint') }}</p>
                {{-- N2: "No, invoices only" first and chosen; budgets, cost centres and funds only open under "Yes". --}}
                @foreach (['no' => __('install.accounting_no'), 'yes' => __('install.accounting_yes')] as $value => $label)
                    <label class="flex items-center gap-2 py-1">
                        <input type="radio" name="accounting" value="{{ $value }}" @checked($accounting === $value) required data-accounting-choice>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
                <div class="ml-6 mt-1 border-l-2 border-kasmin-100 pl-3" data-accounting-parts @if ($accounting !== 'yes') hidden @endif>
                    <p class="mb-1 text-sm text-kasmin-700">{{ __('install.wizard.accounting_parts') }}</p>
                    @foreach (['budgets', 'cost_centers', 'funds'] as $part)
                        <label class="flex items-start gap-2 py-1">
                            <input type="checkbox" name="{{ $part }}" value="1" @checked($old($part, $given[$part] ?? '')) class="mt-1">
                            <span><span class="font-medium">{{ __('install.parts.'.$part) }}</span><br><span class="text-sm text-kasmin-700">{{ __('install.parts_hint.'.$part) }}</span></span>
                        </label>
                    @endforeach
                </div>
                <noscript><style>[data-accounting-parts], [data-defaults-hint] { display: block !important; }</style></noscript>
            </fieldset>
            {{-- 96A: the prefix of the tables; 83A: what the database holds already. --}}
            @if ($prefixUsed || $tables['foreign'] !== [] || $tables['conflicting'] !== [])
                <fieldset class="rounded-lg border border-kasmin-200 p-3" data-database>
                    <legend class="px-1 text-sm font-semibold">{{ __('install.database') }}</legend>
                    @if ($prefixUsed && $prefixChoosable)
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('install.prefix.label') }}</span>
                            <input name="db_prefix" maxlength="{{ \App\Support\Schema\Tables::MAX_PREFIX }}" pattern="[a-z_][a-z0-9_]*" autocomplete="off" value="{{ $old('db_prefix', $prefix) }}" class="{{ $input }}" data-db-prefix>
                            <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.prefix.hint') }}</span>
                        </label>
                    @elseif ($prefixUsed)
                        <p class="text-sm" data-db-prefix-given><span class="font-medium">{{ __('install.prefix.label') }}:</span> <code>{{ $prefix === '' ? __('install.prefix.none') : $prefix }}</code><br><span class="text-kasmin-700">{{ __('install.prefix.given') }}</span></p>
                    @endif
                    @if ($tables['conflicting'] !== [])
                        <p class="mt-2 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-tables-conflicting>{{ __('install.tables.conflicting', ['count' => count($tables['conflicting']), 'tables' => \App\Http\Controllers\InstallController::names($tables['conflicting']), 'prefix' => $prefix === '' ? __('install.prefix.none') : $prefix]) }}</p>
                    @endif
                    @if ($tables['installations'] !== [])
                        <p class="mt-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" data-tables-installations>{{ __('install.tables.installations', ['prefixes' => implode(', ', array_map(fn ($p) => $p === '' ? __('install.prefix.none') : $p, $tables['installations']))]) }}</p>
                    @endif
                    @if ($tables['foreign'] !== [])
                        <p class="mt-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="status" data-tables-foreign>
                            {{ __('install.tables.foreign', ['count' => count($tables['foreign']), 'tables' => \App\Http\Controllers\InstallController::names($tables['foreign'])]) }}
                            @if ($prefixUsed){{ $prefix === '' ? __('install.tables.recommend', ['prefix' => \App\Support\Schema\Tables::PROPOSED_PREFIX]) : __('install.tables.left_alone', ['prefix' => $prefix]) }}@endif
                        </p>
                    @endif
                </fieldset>
            @endif
            @if ($disclaimerDone)
                <p class="text-sm text-kasmin-700" data-disclaimer-done>✓ {{ __('install.wizard.disclaimer_done') }}</p>
            @else
                <fieldset class="rounded-lg border border-kasmin-200 p-3" data-disclaimer>
                    <legend class="px-1 text-sm font-semibold">{{ __('system.disclaimer.title') }}</legend>
                    <p class="mb-2 text-sm text-kasmin-700">{{ __('install.disclaimer_hint') }}</p>
                    <p class="mb-3 text-sm">{{ \App\Support\System\Disclaimer::text() }}</p>
                    <label class="flex items-start gap-2 text-sm font-medium">
                        <input type="checkbox" name="disclaimer" value="1" required @checked(old('disclaimer')) class="mt-1">
                        <span>{{ __('system.disclaimer.accept') }}</span>
                    </label>
                </fieldset>
            @endif
            <script>
            (function () {
                function each(sel, fn) { document.querySelectorAll(sel).forEach(fn); }
                each('[data-accounting-choice]', function (r) { r.addEventListener('change', function () { document.querySelector('[data-accounting-parts]').hidden = document.querySelector('[data-accounting-choice][value=yes]').checked === false; }); });
                each('[data-template-choice]', function (r) { r.addEventListener('change', function () { each('[data-defaults-hint]', function (p) { p.hidden = p.dataset.defaultsHint !== r.value; }); }); });
            })();
            </script>
        @endif

        <div class="flex flex-wrap justify-between gap-3 pt-2">
            @if ($step > 4)
                <button type="submit" name="action" value="back" formnovalidate class="rounded-lg border border-kasmin-200 px-4 py-3">{{ __('setup.common.back') }}</button>
            @else
                <span></span>
            @endif
            @unless ($step === 5 && $mailGiven && old('mail') === null)
                <button type="submit" name="action" value="next" @disabled($step === 7 && ! $passes) class="rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white hover:bg-kasmin-700 disabled:opacity-50" data-next>
                    {{ $step === 7 ? __('install.wizard.install') : ($step === 5 ? __('install.wizard.check_next') : __('setup.common.next')) }}
                </button>
            @endunless
        </div>
    </form>
@endsection
