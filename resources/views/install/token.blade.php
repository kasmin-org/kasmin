@extends('layouts.plain')

@section('title', __('install.title'))

@section('content')
    <div class="mb-4 flex justify-end gap-3 text-sm">
        <a href="?lang=de" class="underline">Deutsch</a>
        <a href="?lang=en" class="underline">English</a>
    </div>
    <h1 class="mb-2 text-2xl font-semibold">{{ __('install.title') }}</h1>
    <div class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="alert" data-install-token>
        <p class="mb-2 font-semibold">{{ $wrong ? __('install.token.wrong') : __('install.token.needed') }}</p>
        <p class="mb-2">{{ __('install.token.why') }}</p>
        <ul class="list-disc space-y-1 pl-5">
            <li>{{ __('install.token.from_setup_handover') }}</li>
            @if ($configured)
                <li>{{ __('install.token.from_env') }}</li>
            @else
                <li>{{ __('install.token.from_file', ['file' => $file]) }}</li>
            @endif
            <li>{{ __('install.token.from_docker') }}</li>
        </ul>
    </div>
    {{-- POST, so that the token is not part of an address (access log, history of the browser, Referer). --}}
    <form method="post" action="{{ url('/install/handover') }}" class="space-y-3">
        <input type="hidden" name="lang" value="{{ app()->getLocale() }}">
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('install.token.label') }}</span>
            <input name="token" required autocomplete="off" class="w-full rounded-lg border border-kasmin-field px-3 py-2">
        </label>
        <button type="submit" class="w-full rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white hover:bg-kasmin-700">{{ __('install.token.submit') }}</button>
    </form>
    <p class="mt-4 text-sm"><a class="underline" href="{{ \App\Support\System\Docs::url('installation/technical/installer') }}" target="_blank" rel="noopener">{{ __('install.token.docs') }}</a></p>
@endsection
