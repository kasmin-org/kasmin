@extends('layouts.plain')
@section('title', __('auth_link.title'))
@section('content')
    @if (session('status'))<div class="mb-4 rounded-lg notice-success p-3 text-sm" role="status">{{ session('status') }}</div>@endif
    {{-- 0.45: on the way to the admin interface a blocking notice without JavaScript, for the portal only a hint. --}}
    <x-needs-javascript :blocking="$forAdmin ?? false" />
    <h1 class="mb-2 text-2xl font-semibold">{{ __('auth_link.title') }}</h1>
    <p class="mb-6 text-kasmin-muted">{{ __('auth_link.intro') }}</p>
    @if ($errors->any())<div class="mb-4 rounded-lg notice-error p-3 text-sm" role="alert">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('login.send') }}" class="space-y-4">
        @csrf
        <label class="block">
            <span class="mb-1 block text-sm font-medium">{{ __('auth_link.email') }}</span>
            <input type="email" name="email" data-check="dotless-email" required autocomplete="email" autofocus value="{{ old('email') }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3 text-base">
        </label>
        <button class="w-full rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white hover:bg-kasmin-700">{{ __('auth_link.send') }}</button>
    </form>
@endsection
