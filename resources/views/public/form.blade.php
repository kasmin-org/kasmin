@extends('layouts.plain')
@section('title', $title)
@section('content')
    <h1 class="mb-2 text-2xl font-semibold">{{ $title }}</h1>
    @if ($intro)<p class="mb-4 whitespace-pre-line text-kasmin-muted">{{ $intro }}</p>@endif
    @if ($sent)
        <div class="rounded-lg notice-success p-4" role="status">{{ __('public.sent') }}</div>
    @elseif ($state !== 'open')
        <div class="rounded-lg bg-summer-500/20 p-4" role="status">{{ $state === 'early' ? __('public.early', ['date' => $form?->opens_at?->isoFormat('LLL')]) : __('public.closed') }}</div>
    @else
        @if ($places)<p class="mb-4 font-medium">{{ $places }}</p>@endif
        {{-- The messages stand at their fields; above only a short note and what belongs to no field (e.g. the spam check). --}}
        @include('public.error-summary')
        <p class="mb-4 text-sm text-kasmin-muted">{{ __('public.required_note') }}</p>
        <form method="post" action="{{ $action }}" class="space-y-4">
            @csrf
            <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
            <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
            @include('public.name-fields')
            @if ($askEmail)
                @include('public.input', ['name' => 'email', 'label' => \App\Support\People\CoreFields::label('email'), 'core' => 'email', 'type' => 'email', 'required' => true, 'max' => 254, 'autocomplete' => 'email'])
            @endif
            @if ($askBirthDate)
                @if (($minAge ?? 0) > 0)<p class="text-sm text-kasmin-muted">{{ \App\Support\Events\PublicForms::minimumAgeHint($form) }}</p>@endif
                <div>
                    <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('birth_date') }}<x-required-mark /></span><x-core-help field="birth_date" />
                        <x-date-input name="birth_date" :label="\App\Support\People\CoreFields::label('birth_date')" birth required :value="old('birth_date')" :max="\App\Support\LocalTime::today()->toDateString()" autocomplete="bday" aria-describedby="birth_date-age birth_date-error" :aria-invalid="$errors->has('birth_date') || $errors->has('too_young') ? 'true' : null" /></label>
                    <x-age-today for="birth_date" :value="old('birth_date')" />
                    {{-- Younger than the minimum age of the form – only then the text for children, with the way to the portal. --}}
                    @include('public.field-error', ['id' => 'birth_date', 'keys' => ['birth_date', 'too_young']])
                    @if ($errors->has('too_young') && \App\Support\People\Children::used())<p class="mt-1 text-sm"><a href="{{ route('login') }}" target="_top" class="inline-flex min-h-11 items-center font-semibold underline">{{ __('public.too_young_link') }}</a></p>@endif
                </div>
            @endif
            {{-- The fixed fields by their own names; one hidden in the portal is not asked. --}}
            @if ($askPhone ?? false)
                @include('public.input', ['name' => 'phone', 'label' => \App\Support\People\CoreFields::label('mobile'), 'core' => 'mobile', 'type' => 'tel', 'required' => false, 'max' => 40, 'autocomplete' => 'tel'])
            @endif
            @if ($askAddress ?? null)
                {{-- The address of the person: optional or required, as the form says. --}}
                @php($addressRequired = $askAddress === 'required')
                <fieldset class="space-y-4">
                    <legend class="mb-1 text-sm font-medium">{{ \App\Support\People\CoreFields::label('address') }}@if ($askAddress === 'optional') <span class="font-normal text-kasmin-muted">({{ __('public_minors.optional') }})</span>@endif</legend>
                    <x-core-help field="address" />
                    @include('public.input', ['name' => 'street', 'label' => __('admin.person.street'), 'placeholder' => __('admin.person.street_example'), 'required' => $addressRequired, 'max' => 200, 'autocomplete' => 'street-address'])
                    <div class="grid gap-4 sm:grid-cols-3">
                        @include('public.input', ['name' => 'postal_code', 'label' => __('admin.person.postal_code'), 'required' => $addressRequired, 'max' => 16, 'autocomplete' => 'postal-code', 'place' => 'code'])
                        @include('public.input', ['name' => 'city', 'label' => __('admin.person.city'), 'required' => $addressRequired, 'max' => 120, 'autocomplete' => 'address-level2', 'place' => 'city', 'wrapper' => 'sm:col-span-2'])
                    </div>
                    @include('public.places-script')
                    @if ($askCountry ?? false)
                    <div>
                        <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('country') }} <span class="font-normal text-kasmin-muted">({{ __('public_minors.country_pick_hint') }})</span></span><x-core-help field="country" />
                            @include('public.country-select', ['selected' => old('country'), 'empty' => __('public_minors.country_own'), 'class' => 'w-full rounded-lg border border-kasmin-field px-3 py-3'])</label>
                        @include('public.field-error', ['id' => 'country', 'keys' => 'country'])
                    </div>
                    @endif
                </fieldset>
            @endif
            @foreach ($fields as $field)
                @include('portal.forms.field', ['field' => $field, 'values' => old('values', [])])
            @endforeach
            @if ($askAgeConfirmation ?? false)
                @include('public.checkbox', ['name' => 'age_confirmed', 'text' => __('public.age_confirmation', ['age' => $minAge]), 'required' => \App\Support\Events\PublicForms::ageConfirmationMessage($form)])
            @endif
            @include('public.privacy-consent')
            @if ($askNewsletter)
                @include('public.checkbox', ['name' => 'newsletter', 'text' => __('public.newsletter_consent'), 'required' => null])
            @endif
            {{-- Membership for the duration of the event: a required consent, kept with the registration. --}}
            @if (! empty($membershipConsent))
                @include('public.checkbox', ['name' => 'membership_consent', 'text' => $membershipConsent, 'required' => __('event_memberships.consent_required')])
            @endif
            @if ($askEmail)<x-proof-of-work />@endif
            <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('public.submit') }}</button>
            <x-public-form-check />
        </form>
    @endif
@endsection
