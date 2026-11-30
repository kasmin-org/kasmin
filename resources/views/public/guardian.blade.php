@extends('layouts.plain')
@section('title', __('portal.guardian_invitation'))
@section('content')
    <h1 class="mb-2 text-2xl font-semibold">{{ __('portal.guardian_invitation') }}</h1>
    @if ($done)
        <p role="status">{{ __('portal.guardian_done') }}</p>
        <p class="mt-4 text-sm"><a class="underline" href="{{ route('login') }}">{{ __('public.to_login') }}</a></p>
    @elseif (isset($error))
        <p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-800">{{ $error }}</p>
    @else
        {{-- Named by a minor on a public form (V9), or invited by a legal guardian (RG07). --}}
        <p class="mb-4">{{ isset($child) && $child !== null ? __('public_minors.page_text', ['child' => $child]) : __('portal.mail_guardian_text', ['host' => $host]) }}</p>
        <form method="post" action="{{ route('guardian.invitation.accept', $token) }}">@csrf
            <button class="w-full rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white">{{ isset($child) && $child !== null ? __('public_minors.accept') : __('portal.guardian_accept') }}</button>
        </form>
    @endif
@endsection
