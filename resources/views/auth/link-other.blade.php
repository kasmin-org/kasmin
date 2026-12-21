@extends('layouts.plain')
@section('title', __('auth_link.other_title'))
@section('content')
    {{-- A login link opened where somebody else is logged in. Showing this page uses nothing (GET). --}}
    <h1 class="mb-2 text-2xl font-semibold">{{ __('auth_link.other_title') }}</h1>
    <p class="mb-6 text-kasmin-muted" data-link-owner>{{ __($intro ?? 'auth_link.other_intro', ['owner' => $owner, 'current' => $current]) }}</p>

    @if ($code !== null)
        <section class="mb-6" aria-labelledby="other-code">
            <h2 id="other-code" class="mb-2 text-lg font-semibold">{{ __('auth_link.other_code_title') }}</h2>
            <p class="mb-3 text-sm">{{ __('auth_link.other_code_intro') }}</p>
            <p class="select-all rounded-lg bg-kasmin-100 px-4 py-3 text-center font-mono text-3xl font-bold tracking-widest" data-login-code>{{ $code }}</p>
        </section>
    @else
        <p class="mb-6 text-sm">{{ __('auth_link.other_link_hint') }}</p>
    @endif

    {{-- Never switches the person of this browser by itself: whoever is logged in has to log out first. --}}
    <section class="mb-6" aria-labelledby="other-logout" data-log-out-first>
        <h2 id="other-logout" class="mb-2 text-lg font-semibold">{{ __('auth_link.other_logout_title') }}</h2>
        <p class="text-sm">{{ __('auth_link.other_logout_intro', ['owner' => $owner, 'current' => $current]) }}</p>
    </section>

    <p class="text-sm"><a class="underline" href="{{ route('portal') }}">{{ __('auth_link.other_back', ['current' => $current]) }}</a></p>
@endsection
