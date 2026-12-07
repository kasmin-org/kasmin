@extends('layouts.plain')

@section('title', __('install.done_title'))

@section('content')
    <h1 class="mb-2 text-2xl font-semibold">{{ __('install.done_title') }}</h1>
    <p class="mb-4">{{ __('install.done_text', ['version' => $version]) }}</p>
    {{-- 02b: whether the mail with the login link can reach the first administrator. --}}
    @if (($mailTest ?? 'none') === 'passed')
        {{-- N2: the mail step checked the login (and sent a test mail where an address was given); the login mail takes the same way. --}}
        <p class="mb-4 rounded-lg bg-kasmin-100 p-3 text-sm" data-mail-passed>{{ ($mailTestTo ?? null) !== null ? __('install.mail.checked_mail', ['to' => $mailTestTo]).' ' : '' }}{{ __('install.mail.done_passed', ['to' => $adminEmail]) }}</p>
    @elseif (in_array($mailTest ?? 'none', ['skipped', 'given'], true))
        <p class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="alert" data-mail-skipped>{{ __('install.mail.done_skipped', ['to' => $adminEmail]) }}</p>
    @else
        <p class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="alert" data-mail-none>{{ __('install.mail.done_none', ['to' => $adminEmail ?? '']) }}</p>
    @endif
    @if (($mailTest ?? 'none') !== 'passed')
        <p class="mb-4 text-sm"><a class="underline" href="{{ \App\Support\System\Docs::url('operations/installation') }}#{{ app()->getLocale() === 'de' ? 'mailserver' : 'mail-server' }}" target="_blank" rel="noopener">{{ __('install.mail.docs') }}</a></p>
    @endif
    @if (\App\Support\System\CronCommands::needed())
        {{-- N2: the cron job of this installation, ready to copy. --}}
        <section class="mb-6 rounded-lg border border-kasmin-200 p-3" data-install-cron>
            <h2 class="mb-2 font-semibold">{{ __('system.cron_commands.title') }}</h2>
            <x-cron-commands />
        </section>
    @endif
    <a href="{{ url('/') }}" class="inline-block rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white">{{ __('install.to_start') }}</a>
@endsection
