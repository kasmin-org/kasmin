@extends('layouts.plain')
@section('title', __('newsletter.page_title'))
@section('content')
    @if (session('status'))<div class="mb-4 rounded-lg notice-success p-3 text-sm" role="status">{{ session('status') }}</div>@endif
    <h1 class="mb-2 text-2xl font-semibold">{{ __('newsletter.page_title') }}</h1>
    <p class="mb-6 text-kasmin-muted">{{ __($subscribed ? 'newsletter.page_subscribed' : 'newsletter.page_not_subscribed', ['name' => $person->fullName()]) }}</p>
    @if ($subscribed)
        <form method="post" action="{{ $action }}">
            @csrf
            <input type="hidden" name="choice" value="off">
            <button class="w-full rounded-lg bg-kasmin-600 px-4 py-3 font-medium text-white hover:bg-kasmin-700">{{ __('newsletter.unsubscribe') }}</button>
        </form>
    @elseif ($enabled)
        <form method="post" action="{{ $action }}">
            @csrf
            <input type="hidden" name="choice" value="on">
            <button class="w-full rounded-lg border border-kasmin-field px-4 py-3 text-left font-medium hover:border-kasmin-600">{{ __('newsletter.subscribe_again') }}</button>
        </form>
    @endif
    <p class="mt-6 text-sm text-kasmin-muted">{{ __('newsletter.page_note') }}</p>
@endsection
