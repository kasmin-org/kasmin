@extends('layouts.plain')
@section('title', $title)
@section('content')
    <h1 class="mb-2 text-2xl font-semibold">{{ $title }}</h1>
    @if ($intro)<p class="mb-4 whitespace-pre-line text-kasmin-700">{{ $intro }}</p>@endif
    @if ($sent)
        <div class="rounded-lg bg-kasmin-100 p-4" role="status">{{ __('public.sent') }}</div>
    @elseif ($state !== 'open')
        <div class="rounded-lg bg-summer-500/20 p-4" role="status">{{ $state === 'early' ? __('public.early', ['date' => $form?->opens_at?->isoFormat('LLL')]) : __('public.closed') }}</div>
    @else
        @if ($places)<p class="mb-4 font-medium">{{ $places }}</p>@endif
        @if ($errors->any())<div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
            {{-- Younger than the minimum age of the form (B1): the legal guardian registers the child in the portal. --}}
            @if (($errors->has('too_young') || $errors->has('age_confirmed')) && \App\Support\People\Children::used())<p class="mt-2"><a href="{{ route('login') }}" target="_top" class="font-semibold underline">{{ __('public.too_young_link') }}</a></p>@endif
        </div>@endif
        <form method="post" action="{{ $action }}" class="space-y-4">
            @csrf
            <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
            <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('first_name') }}</span>
                    <input name="first_name" required maxlength="120" value="{{ old('first_name') }}" autocomplete="given-name" class="w-full rounded-lg border border-kasmin-200 px-3 py-3"></label>
                <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('last_name') }}</span>
                    <input name="last_name" required maxlength="120" value="{{ old('last_name') }}" autocomplete="family-name" class="w-full rounded-lg border border-kasmin-200 px-3 py-3"></label>
            </div>
            @if ($askEmail)
                <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('email') }}</span>
                    <input type="email" name="email" required maxlength="254" value="{{ old('email') }}" autocomplete="email" class="w-full rounded-lg border border-kasmin-200 px-3 py-3"></label>
            @endif
            @if ($askBirthDate)
                @if (($minAge ?? 0) > 0)<p class="text-sm text-kasmin-700">{{ \App\Support\Events\PublicForms::minimumAgeHint($form) }}</p>@endif
                <div>
                    <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('birth_date') }}</span>
                        <input type="date" id="birth_date" name="birth_date" required value="{{ old('birth_date') }}" autocomplete="bday" aria-describedby="birth_date-age" class="w-full rounded-lg border border-kasmin-200 px-3 py-3"></label>
                    <x-age-today for="birth_date" :value="old('birth_date')" />
                </div>
            @endif
            {{-- N8 (241B): the fixed fields by their own names; one hidden in the portal is not asked. --}}
            @if ($askPhone ?? false)
                <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('mobile') }}</span>
                    <input type="tel" name="phone" maxlength="40" value="{{ old('phone') }}" autocomplete="tel" class="w-full rounded-lg border border-kasmin-200 px-3 py-3"></label>
            @endif
            @if ($askAddress ?? null)
                {{-- The address of the person (V9): optional or required, as the form says. --}}
                <fieldset class="space-y-4">
                    <legend class="mb-1 text-sm font-medium">{{ \App\Support\People\CoreFields::label('address') }}@if ($askAddress === 'optional') <span class="font-normal text-kasmin-700">({{ __('public_minors.optional') }})</span>@endif</legend>
                    <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.street') }}</span>
                        <input name="street" @required($askAddress === 'required') maxlength="200" value="{{ old('street') }}" autocomplete="street-address" class="w-full rounded-lg border border-kasmin-200 px-3 py-3"></label>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.postal_code') }}</span>
                            <input name="postal_code" @required($askAddress === 'required') maxlength="16" value="{{ old('postal_code') }}" autocomplete="postal-code" class="w-full rounded-lg border border-kasmin-200 px-3 py-3"></label>
                        <label class="block sm:col-span-2"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.city') }}</span>
                            <input name="city" @required($askAddress === 'required') maxlength="120" value="{{ old('city') }}" autocomplete="address-level2" class="w-full rounded-lg border border-kasmin-200 px-3 py-3"></label>
                    </div>
                    @if ($askCountry ?? false)
                    <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('country') }} <span class="font-normal text-kasmin-700">({{ __('public_minors.country_pick_hint') }})</span></span>
                        @include('public.country-select', ['selected' => old('country'), 'empty' => __('public_minors.country_own'), 'class' => 'w-full rounded-lg border border-kasmin-200 px-3 py-3'])</label>
                    @endif
                </fieldset>
            @endif
            @foreach ($fields as $field)
                @include('portal.forms.field', ['field' => $field, 'values' => old('values', [])])
            @endforeach
            @if ($askAgeConfirmation ?? false)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="age_confirmed" value="1" required class="mt-1" @checked(old('age_confirmed'))> <span>{{ __('public.age_confirmation', ['age' => $minAge]) }}</span></label>@endif
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="privacy" value="1" required class="mt-1"> <span>{{ __('portal.privacy_consent') }}</span></label>
            @if ($askNewsletter)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="newsletter" value="1" class="mt-1"> <span>{{ __('public.newsletter_consent') }}</span></label>@endif
            {{-- Membership for the duration of the event (V3): a required consent, kept with the registration. --}}
            @if (! empty($membershipConsent))<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="membership_consent" value="1" required class="mt-1" @checked(old('membership_consent'))> <span>{{ $membershipConsent }}</span></label>@endif
            @if ($askEmail)<x-proof-of-work />@endif
            <button class="w-full rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white">{{ __('public.submit') }}</button>
        </form>
    @endif
@endsection
