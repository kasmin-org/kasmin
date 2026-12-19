@extends('layouts.plain')
@section('title', __('portal.profile'))
@section('content')
    <p class="mb-4 text-sm"><a class="underline" href="{{ route('portal') }}">← {{ __('portal.title') }}</a></p>
    <h1 class="mb-4 text-2xl font-semibold">{{ __('portal.profile') }}</h1>
    @if (session('status'))<div class="mb-4 rounded-lg notice-success p-3 text-sm" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mb-4 rounded-lg notice-error p-3 text-sm" role="alert">{{ $errors->first() }}</div>@endif
    @php($input = 'w-full rounded-lg border border-kasmin-field px-3 py-3')

    {{-- N3: one e-mail address (login, information, invoices) and one mobile number; a new address counts once it is confirmed.
         N7 (204A): in the order of the page of the fields, with their names; the mobile number and the address only when the
         portal shows them (the e-mail address always: it is the login). --}}
    @foreach (\App\Support\People\CoreFields::ordered(['email', 'mobile', 'address']) as $core)
        @switch($core)
            @case('email')
                <h2 class="mb-2 text-lg font-semibold">{{ \App\Support\People\CoreFields::label('email') }}</h2><x-core-help field="email" />
                <div class="mb-6 rounded-xl border border-kasmin-line p-4 text-sm">
                    @if ($email !== null)<p class="font-medium">{{ $email->value }}</p>@endif
                    <form method="post" action="{{ route('portal.profile.email') }}" class="mt-2 space-y-2">@csrf
                        <input type="email" name="email" required maxlength="254" placeholder="{{ __($email !== null ? 'portal.new_email' : 'portal.add_email') }}" aria-label="{{ __($email !== null ? 'portal.new_email' : 'portal.add_email') }}" class="{{ $input }}">
                        <button class="rounded-lg bg-white px-4 py-2 font-semibold ring-1 ring-kasmin-field">{{ __($email !== null ? 'portal.change' : 'portal.add_email') }}</button>
                        <p class="text-kasmin-muted">{{ __('portal.email_hint') }}</p>
                    </form>
                </div>
                @break
            @case('mobile')
                @if (\App\Support\People\CoreFields::shownInPortal('mobile'))
                    <h2 class="mb-2 text-lg font-semibold">{{ \App\Support\People\CoreFields::label('mobile') }}</h2><x-core-help field="mobile" />
                    <form method="post" action="{{ route('portal.profile.mobile') }}" class="mb-6 space-y-2" data-core-field="mobile">@csrf
                        <input type="tel" name="mobile" value="{{ old('mobile', $person->mobile) }}" maxlength="40" autocomplete="tel" placeholder="{{ __('portal.add_phone') }}" aria-label="{{ \App\Support\People\CoreFields::label('mobile') }}" @required(\App\Support\People\CoreFields::required('mobile')) class="{{ $input }}">
                        <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('portal.save') }}</button>
                    </form>
                @endif
                @break
            @case('address')
                @if (\App\Support\People\CoreFields::shownInPortal('address'))
                    <h2 class="mb-2 text-lg font-semibold">{{ \App\Support\People\CoreFields::label('address') }}</h2>
                    @include('portal.profile.address', ['action' => route('portal.profile.address'), 'subject' => $person])
                @endif
                @break
        @endswitch
    @endforeach
    @include('portal.fields', ['subject' => $person])

    @if ($sessions !== [])
        <h2 class="mb-2 text-lg font-semibold">{{ __('portal.sessions') }}</h2>
        <p class="mb-2 text-sm">{{ __('portal.sessions_hint') }}</p>
        <p class="mb-2 text-sm text-kasmin-muted">{{ __('portal.sessions_duration', ['days' => \App\Support\Auth\RememberedDevices::DAYS, 'minutes' => (int) config('session.lifetime', 120)]) }}</p>
        <ul class="mb-3 text-sm" data-sessions>
            @foreach ($sessions as $s)
                <li class="border-b border-kasmin-line py-2">{{ $s['device'] }} · {{ $s['ip'] }} · {{ $s['last']->isoFormat('LLL') }}@if ($s['current']) · <strong>{{ __('portal.sessions_this') }}</strong>@endif
                    <br><span class="text-kasmin-muted" data-until="{{ $s['until']->toIso8601String() }}">{{ __('portal.sessions_until', ['date' => $s['until']->isoFormat('LLL')]) }}</span></li>
            @endforeach
        </ul>
        @if (collect($sessions)->contains('current', false))
            <form method="post" action="{{ route('portal.profile.sessions') }}" class="mb-6">@csrf
                <button class="rounded-lg bg-white px-4 py-2 text-sm font-semibold ring-1 ring-kasmin-field">{{ __('portal.sessions_end') }}</button>
            </form>
        @else
            <div class="mb-6"></div>
        @endif
    @endif

    @include('portal.profile.newsletter', ['person' => $person])
    @include('portal.profile.calendar', ['person' => $person])

    <h2 class="mb-2 text-lg font-semibold">{{ __('portal.mail_links') }}</h2>
    <p class="mb-2 text-sm">{{ __('portal.mail_links_hint') }}</p>
    <form method="post" action="{{ route('portal.profile.links') }}" class="mb-6" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ __('portal.mail_links_confirm') }}">@csrf
        <button class="rounded-lg bg-white px-4 py-2 text-sm font-semibold ring-1 ring-kasmin-field">{{ __('portal.mail_links_end') }}</button>
    </form>

    <h2 class="mb-2 text-lg font-semibold">{{ __('portal.my_data') }}</h2>
    <p class="mb-2 text-sm">{{ \App\Support\People\Children::text('portal.export_hint') }}</p>
    <a class="inline-block rounded-lg bg-white px-4 py-2 text-sm font-semibold ring-1 ring-kasmin-field" href="{{ route('portal.profile.export') }}">{{ __('portal.export') }}</a>

    {{-- Asking for the deletion of the own data (V17), also possible by the link in every mail and by mail or letter. --}}
    <h2 class="mb-2 mt-6 text-lg font-semibold">{{ __('portal.deletion_title') }}</h2>
    @if ($deletionRequested)
        <p class="mb-2 text-sm" data-deletion-requested>{{ __('portal.deletion_pending', ['date' => $deletionRequested->isoFormat('LL')]) }}</p>
    @else
        <p class="mb-2 text-sm">{{ __('portal.deletion_hint') }}</p>
        <form method="post" action="{{ route('portal.profile.deletion') }}" class="mb-6 space-y-2" data-deletion-form>@csrf
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required class="mt-1"> <span>{{ __('portal.deletion_confirm') }}</span></label>
            <button class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-red-700 ring-1 ring-red-200">{{ __('portal.deletion_request') }}</button>
        </form>
    @endif
@endsection
