@extends('layouts.plain')
@section('title', $title)
@section('content')
    <h1 class="mb-2 text-2xl font-semibold">{{ $title }}</h1>
    <p class="mb-6 whitespace-pre-line text-kasmin-muted">{{ $intro }}</p>
    @if ($state !== 'open')
    <div class="rounded-lg bg-summer-500/20 p-4" role="status">{{ $state === 'early' ? __('public.early', ['date' => $form->opens_at?->isoFormat('LLL')]) : __('public.closed') }}</div>
    @else
    {{-- G2: the messages stand at their fields; above only a short note and the message of the spam check. --}}
    @include('public.error-summary')
    <p class="mb-4 text-sm text-kasmin-muted">{{ __('public.required_note') }}</p>
    {{-- 02e: embedded on another website, the sign-up continues with the page of the code, which needs the session – so the form
         is sent in the whole window (target _top), where Kasmin is the website itself; a frame never gets its cookie. --}}
    <form method="post" action="{{ $action }}" class="space-y-4" @if (request()->boolean('embed')) target="_top" data-embed-top @endif>
        @csrf
        <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
        @include('public.name-fields')
        @include('public.input', ['name' => 'email', 'label' => __('auth_link.email'), 'type' => 'email', 'required' => true, 'max' => 254, 'autocomplete' => 'email'])
        {{-- The minimum age of the sign-up form (B1): a tick, as the form has no date of birth (G37: its message asks to confirm). --}}
        @if (($form ?? null) !== null && \App\Support\Events\PublicForms::asksAgeConfirmation($form))
            @include('public.checkbox', ['name' => 'age_confirmed', 'text' => __('public.age_confirmation', ['age' => \App\Support\Events\PublicForms::minimumAge($form)]), 'required' => \App\Support\Events\PublicForms::ageConfirmationMessage($form)])
        @endif
        @include('public.privacy-consent')
        @if ($askNewsletter)
            @include('public.checkbox', ['name' => 'newsletter', 'text' => __('public.newsletter_consent'), 'required' => null])
        @endif
        <x-proof-of-work />
        <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('portal.register_submit') }}</button>
        <x-public-form-check />
    </form>
    @endif
    <p class="mt-4 text-sm"><a class="inline-flex min-h-11 items-center underline" href="{{ route('login') }}" @if (request()->boolean('embed')) target="_top" @endif>{{ __('portal.have_account') }}</a></p>
@endsection
