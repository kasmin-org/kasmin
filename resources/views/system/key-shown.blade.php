@extends('layouts.plain')

@section('title', __('system.key_backup.shown_title'))

@section('content')
    <h1 class="mb-2 text-2xl font-semibold">{{ __('system.key_backup.shown_title') }}</h1>
    <p class="mb-4 text-sm text-kasmin-muted">{{ __('system.key_backup.shown_intro') }}</p>
    <pre class="mb-2 overflow-x-auto whitespace-pre-wrap break-all rounded-lg bg-kasmin-page p-3 font-mono text-sm ring-1 ring-kasmin-field" data-key>{{ $lines }}</pre>
    <p class="mb-4 text-xs text-kasmin-muted">{{ __('system.key_backup.fingerprint', ['fingerprint' => $fingerprint]) }}</p>
    <p class="mb-6 rounded-lg bg-summer-500/20 p-3 text-sm" role="note">{{ __('system.key_backup.shown_warning') }}</p>
    <a href="{{ $back }}" class="inline-block rounded-lg bg-kasmin-600 px-4 py-2 font-semibold text-white hover:bg-kasmin-700">{{ __('system.key_backup.shown_done') }}</a>
@endsection
