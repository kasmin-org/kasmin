@extends('layouts.plain')

@section('title', __('install.done_title'))
{{-- N10 (4, 7): like the steps of the installer – as wide as the set-up script, neutral background, dark text. --}}
@section('width', 'max-w-2xl')
@section('body_class', 'bg-kasmin-page text-kasmin-text')
@section('card', 'ring-kasmin-line')

@section('content')
    <h1 class="mb-2 text-2xl font-semibold">{{ __('install.done_title') }}</h1>
    <p class="mb-4">{{ __('install.done_text', ['version' => $version]) }}</p>
    {{-- 02b: whether the mail with the login link can reach the first administrator. --}}
    @if (($mailTest ?? 'none') === 'passed')
        {{-- N2: the mail step checked the login (and sent a test mail where an address was given); the login mail takes the same way. --}}
        <p class="mb-4 rounded-lg notice-success p-3 text-sm" role="status" data-mail-passed>{{ ($mailTestTo ?? null) !== null ? __('install.mail.checked_mail', ['to' => $mailTestTo]).' ' : '' }}{{ __('install.mail.done_passed', ['to' => $adminEmail]) }}</p>
    @elseif (in_array($mailTest ?? 'none', ['skipped', 'given'], true))
        <p class="mb-4 rounded-lg notice-warning p-3 text-sm" role="alert" data-mail-skipped>{{ __('install.mail.done_skipped', ['to' => $adminEmail]) }}</p>
    @else
        <p class="mb-4 rounded-lg notice-warning p-3 text-sm" role="alert" data-mail-none>{{ __('install.mail.done_none', ['to' => $adminEmail ?? '']) }}</p>
    @endif
    @if (($mailTest ?? 'none') !== 'passed')
        <p class="mb-4 text-sm"><a class="text-kasmin-text underline hover:decoration-2" href="{{ \App\Support\System\Docs::url('operations/installation') }}#{{ app()->getLocale() === 'de' ? 'mailserver' : 'mail-server' }}" target="_blank" rel="noopener">{{ __('install.mail.docs') }}</a></p>
    @endif
    @if (\App\Support\System\CronCommands::needed())
        {{-- N2: the cron job of this installation, ready to copy. --}}
        <section class="mb-6 rounded-lg border border-kasmin-line p-3" data-install-cron>
            <h2 class="mb-2 font-semibold">{{ __('system.cron_commands.title') }}</h2>
            <x-cron-commands />
        </section>
    @endif
    <a href="{{ $open }}" rel="nofollow" class="inline-flex min-h-11 items-center rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white hover:bg-kasmin-700" data-open-kasmin>{{ __('install.open_kasmin') }}</a>
    <p class="mt-2 text-sm text-kasmin-muted">{{ __('install.open_hint') }}</p>
@endsection
