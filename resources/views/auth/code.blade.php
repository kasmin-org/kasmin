@extends('layouts.plain')
@section('title', __('auth_link.code_title'))
@section('content')
    @if (session('status'))<div class="mb-4 rounded-lg notice-success p-3 text-sm" role="status">{{ session('status') }}</div>@endif
    @if ($signUp)
        {{-- After the sign-up form – link OR code, whether or not the address was known. --}}
        <h1 class="mb-2 text-2xl font-semibold">{{ __('auth_link.sign_up_code_title') }}</h1>
        <p class="mb-2 text-lg" data-sign-up-intro>{{ \App\Support\View\StrongTrans::make('auth_link.sign_up_code_intro', [], ['either' => __('auth_link.sign_up_either'), 'or' => __('auth_link.sign_up_or')]) }}</p>
        <p class="mb-6 text-sm text-kasmin-muted">{{ __('auth_link.sign_up_code_browser') }}</p>
    @else
        <h1 class="mb-2 text-2xl font-semibold">{{ __('auth_link.code_title') }}</h1>
        <p class="mb-2 text-kasmin-muted">{{ __('auth_link.code_hint') }}</p>
        <p class="mb-6 text-sm text-kasmin-muted">{{ __('auth_link.code_browser_hint') }}</p>
    @endif
    @if ($errors->any() && ! $errors->has('code'))<div class="mb-4 rounded-lg notice-error p-3 text-sm" role="alert">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('login.code.consume') }}" class="space-y-4">
        @csrf
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('auth_link.email') }}</span>
            <input type="email" name="email" data-check="dotless-email" required value="{{ old('email', $email) }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3 text-base">
        </label>
        <div>
            <label for="code" class="mb-1 block text-sm font-medium">{{ __('auth_link.code') }}</label>
            <x-code-field required :value="old('code')" describedby="code-hint" class="rounded-lg border border-kasmin-field" :error="$errors->first('code') ?: null" :autofocus="$errors->has('code')" />
            <p id="code-hint" class="mt-1 text-sm text-kasmin-muted">{{ __('check.code.hint') }}</p>
        </div>
        <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('auth_link.continue') }}</button>
    </form>
    <p class="mt-4 text-sm text-kasmin-muted" data-nothing-arrived>{{ __('auth_link.nothing_arrived') }}</p>
    <p class="mt-4 text-sm"><a class="underline" href="{{ route('login') }}">{{ __('auth_link.new_link') }}</a></p>
@endsection
