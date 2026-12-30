@extends('layouts.plain')

@section('title', __('install.done_title'))
{{-- Like the steps of the installer – as wide as the set-up script, neutral background, dark text. --}}
@section('width', 'max-w-2xl')
@section('body_class', 'bg-kasmin-page text-kasmin-text')
@section('card', 'ring-kasmin-line')

@section('content')
    <h1 class="mb-2 text-2xl font-semibold">{{ __('install.done_title') }}</h1>
    <p class="mb-4">{{ __('install.done_text', ['version' => $version]) }}</p>
    @if (\App\Support\System\CronCommands::needed())
        {{-- The cron job of this installation, ready to copy. --}}
        <section class="mb-6 rounded-lg border border-kasmin-line p-3" data-install-cron>
            <h2 class="mb-2 font-semibold">{{ __('system.cron_commands.title') }}</h2>
            <x-cron-commands />
        </section>
    @endif
    <a href="{{ $open }}" rel="nofollow" class="inline-flex min-h-11 items-center rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white hover:bg-kasmin-700" data-open-kasmin>{{ __('install.open_kasmin') }}</a>
    <p class="mt-2 text-sm text-kasmin-muted">{{ __('install.open_hint') }}</p>
@endsection
