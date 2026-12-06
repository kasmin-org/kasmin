@extends('layouts.plain')

@section('title', __('install.title'))

@section('content')
    <div class="mb-4 flex justify-end gap-3 text-sm">
        <a href="?lang=de" class="underline">Deutsch</a>
        <a href="?lang=en" class="underline">English</a>
    </div>
    <h1 class="mb-2 text-2xl font-semibold">{{ __('install.title') }}</h1>
    <p class="mb-6 text-kasmin-700">{{ __('install.intro') }}</p>

    <h2 class="mb-2 font-semibold">{{ __('install.requirements') }}</h2>
    <ul class="mb-6 space-y-1 text-sm">
        @foreach ($checks as $check)
            <li class="{{ $check['ok'] ? 'text-kasmin-700' : 'font-semibold text-red-700' }}">
                {{ $check['ok'] ? '✓' : '✗' }} {{ $check['label'] }}
            </li>
        @endforeach
    </ul>

    @unless ($innodb)
        <p class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-innodb-missing>{{ __('install.innodb_missing') }}</p>
    @endunless
    @if ($databaseTooOld)
        <p class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-database-too-old>{{ $databaseTooOld }}</p>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <form method="post" action="{{ url('/install') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ session(\App\Support\Install\InstallToken::SESSION_KEY) }}">
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('install.organisation') }}</span>
            <input name="organisation" required maxlength="200" value="{{ old('organisation', $given['organisation'] ?? '') }}" class="w-full rounded-lg border border-kasmin-200 px-3 py-2">
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('install.locale') }}</span>
            <select name="locale" class="w-full rounded-lg border border-kasmin-200 px-3 py-2">
                <option value="de" @selected(app()->getLocale() === 'de')>Deutsch</option>
                <option value="en" @selected(app()->getLocale() === 'en')>English</option>
            </select>
            <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.locale_hint') }}</span>
        </label>
        {{-- 02e: the public address, detected from the address of this page and only to be confirmed. --}}
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('install.public_url') }}</span>
            <input type="url" name="public_url" required maxlength="200" inputmode="url" value="{{ old('public_url', $publicUrl) }}" data-public-url data-detect="{{ old('public_url') === null && ! $publicUrlGiven ? '1' : '0' }}" id="public_url" class="w-full rounded-lg border border-kasmin-200 px-3 py-2">
            <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.public_url_hint') }}</span>
            {{-- The address as the browser sees it (a proxy in front may hide https from the server); /install is not part of it. --}}
            <script>(function () { var f = document.getElementById('public_url'); if (f && f.dataset.detect === '1') { f.value = location.origin + location.pathname.replace(/\/install\/?$/, ''); } })();</script>
        </label>
        <fieldset data-template>
            <legend class="mb-1 text-sm font-medium">{{ __('install.template') }}</legend>
            <p class="mb-2 text-sm text-kasmin-700">{{ __('install.template_hint') }}</p>
            @foreach (\App\Support\Install\Defaults::TEMPLATES as $template)
                <label class="flex items-start gap-2 py-1">
                    <input type="radio" name="template" value="{{ $template }}" @checked(old('template', $given['template'] ?? 'camp') === $template) required class="mt-1">
                    <span><span class="font-medium">{{ __('install.templates.'.$template) }}</span><br><span class="text-sm text-kasmin-700">{{ __('install.templates_hint.'.$template) }}</span></span>
                </label>
            @endforeach
        </fieldset>
        <fieldset>
            <legend class="mb-1 text-sm font-medium">{{ __('install.defaults') }}</legend>
            <p class="mb-2 text-sm text-kasmin-700">{{ __('install.defaults_hint') }}</p>
            @foreach (['yes' => __('install.defaults_yes'), 'none' => __('install.defaults_none')] as $value => $label)
                <label class="flex items-center gap-2 py-1">
                    <input type="radio" name="defaults" value="{{ $value }}" @checked(old('defaults', $given['defaults'] ?? 'yes') === $value) required>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </fieldset>
        <fieldset data-accounting>
            <legend class="mb-1 text-sm font-medium">{{ __('install.accounting') }}</legend>
            <p class="mb-2 text-sm text-kasmin-700">{{ __('install.accounting_hint') }}</p>
            @foreach (['yes' => __('install.accounting_yes'), 'no' => __('install.accounting_no')] as $value => $label)
                <label class="flex items-center gap-2 py-1">
                    <input type="radio" name="accounting" value="{{ $value }}" @checked(old('accounting', $given['accounting'] ?? 'yes') === $value) required>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
            <div class="ml-6 mt-1 border-l-2 border-kasmin-100 pl-3">
                <p class="mb-1 text-sm text-kasmin-700">{{ __('install.accounting_parts') }}</p>
                @foreach (['budgets', 'cost_centers', 'funds'] as $part)
                    <label class="flex items-start gap-2 py-1">
                        <input type="checkbox" name="{{ $part }}" value="1" @checked(old($part, $given[$part] ?? '')) class="mt-1">
                        <span><span class="font-medium">{{ __('install.parts.'.$part) }}</span><br><span class="text-sm text-kasmin-700">{{ __('install.parts_hint.'.$part) }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('install.admin_name') }}</span>
            <input name="admin_name" required maxlength="200" value="{{ old('admin_name', $given['admin_name'] ?? '') }}" class="w-full rounded-lg border border-kasmin-200 px-3 py-2">
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('install.admin_email') }}</span>
            <input type="email" name="admin_email" required maxlength="254" value="{{ old('admin_email', $given['admin_email'] ?? '') }}" class="w-full rounded-lg border border-kasmin-200 px-3 py-2">
        </label>
        {{-- 02b: the mail server for the mail with the login link; tested before anything is installed. --}}
        @php $input = 'w-full rounded-lg border border-kasmin-200 px-3 py-2'; $mail = old('mail', $given['mail'] ?? 'smtp'); @endphp
        <fieldset class="rounded-lg border border-kasmin-200 p-3" data-mail>
            <legend class="px-1 text-sm font-semibold">{{ __('install.mail.title') }}</legend>
            <p class="mb-2 text-sm text-kasmin-700">{{ __('install.mail.hint') }}</p>
            @error('mail')<p class="mb-2 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-mail-error>{{ $message }}</p>@enderror
            @foreach (['smtp' => __('install.mail.smtp'), 'later' => __('install.mail.later')] as $value => $label)
                <label class="flex items-start gap-2 py-1">
                    <input type="radio" name="mail" value="{{ $value }}" @checked($mail === $value) required class="mt-1">
                    <span>{{ $label }}</span>
                </label>
            @endforeach
            <div class="mt-2 space-y-3 border-l-2 border-kasmin-100 pl-3" data-smtp>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="block sm:col-span-2">
                        <span class="mb-1 block text-sm font-medium">{{ __('install.mail.host') }}</span>
                        <input name="smtp_host" maxlength="255" autocomplete="off" placeholder="smtp.example.org" value="{{ old('smtp_host', $given['smtp_host'] ?? '') }}" class="{{ $input }}">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __('install.mail.port') }}</span>
                        <input name="smtp_port" inputmode="numeric" maxlength="5" placeholder="465" value="{{ old('smtp_port', $given['smtp_port'] ?? '') }}" class="{{ $input }}">
                    </label>
                </div>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('install.mail.encryption') }}</span>
                    <select name="smtp_encryption" class="{{ $input }}">
                        @foreach (['ssl', 'tls'] as $value)
                            <option value="{{ $value }}" @selected(old('smtp_encryption', $given['smtp_encryption'] ?? 'ssl') === $value)>{{ __('install.mail.encryptions.'.$value) }}</option>
                        @endforeach
                    </select>
                    <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.mail.encryption_hint') }}</span>
                </label>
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
                        <input type="email" name="mail_from_address" maxlength="254" placeholder="camp@example.org" value="{{ old('mail_from_address', $given['mail_from_address'] ?? '') }}" class="{{ $input }}">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __('install.mail.from_name') }}</span>
                        <input name="mail_from_name" maxlength="120" value="{{ old('mail_from_name', $given['mail_from_name'] ?? '') }}" class="{{ $input }}">
                        <span class="mt-1 block text-sm text-kasmin-700">{{ __('install.mail.from_name_hint') }}</span>
                    </label>
                </div>
                <p class="text-sm text-kasmin-700">{{ __('install.mail.test_hint') }}</p>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="mail_skip_test" value="1" @checked(old('mail_skip_test')) class="mt-1">
                    <span>{{ __('install.mail.skip_test') }}</span>
                </label>
            </div>
            <p class="mt-3 text-sm text-kasmin-700" data-mail-later>{{ __('install.mail.later_hint') }}</p>
            <p class="mt-2 text-sm text-kasmin-700" data-mail-direct>{{ __('install.mail.direct_hint') }}</p>
        </fieldset>
        {{-- 96A: the prefix of the tables; 83A: what the database holds already. --}}
        @if ($prefixUsed || $tables['foreign'] !== [] || $tables['conflicting'] !== [])
            <fieldset class="rounded-lg border border-kasmin-200 p-3" data-database>
                <legend class="px-1 text-sm font-semibold">{{ __('install.database') }}</legend>
                @if ($prefixUsed && $prefixChoosable)
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ __('install.prefix.label') }}</span>
                        <input name="db_prefix" maxlength="{{ \App\Support\Schema\Tables::MAX_PREFIX }}" pattern="[a-z_][a-z0-9_]*" autocomplete="off" value="{{ old('db_prefix', $prefix) }}" class="w-full rounded-lg border border-kasmin-200 px-3 py-2" data-db-prefix>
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
        <fieldset class="rounded-lg border border-kasmin-200 p-3" data-disclaimer>
            <legend class="px-1 text-sm font-semibold">{{ __('system.disclaimer.title') }}</legend>
            <p class="mb-2 text-sm text-kasmin-700">{{ __('install.disclaimer_hint') }}</p>
            <p class="mb-3 text-sm">{{ \App\Support\System\Disclaimer::text() }}</p>
            <label class="flex items-start gap-2 text-sm font-medium">
                <input type="checkbox" name="disclaimer" value="1" required @checked(old('disclaimer')) class="mt-1">
                <span>{{ __('system.disclaimer.accept') }}</span>
            </label>
        </fieldset>
        <button type="submit" @disabled(! $passes) class="w-full rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white hover:bg-kasmin-700 disabled:opacity-50">
            {{ __('install.submit') }}
        </button>
    </form>
@endsection
