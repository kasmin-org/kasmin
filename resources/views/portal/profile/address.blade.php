{{-- The address of a person: the own one in the profile, a child's one on its page. Required and the country as
     set on the page of the fields. --}}
@php($input = 'w-full rounded-lg border border-kasmin-field px-3 py-3')
@php($addressRequired = \App\Support\People\CoreFields::required('address'))
{{-- Where the portal does not show the country, it stays as it is: postal code and place are looked up there. --}}
@php($stored = \App\Support\People\CoreFields::shownInPortal('country') ? null : $subject->country)
<form method="post" action="{{ $action }}" class="mb-6 space-y-2" data-address-form>@csrf
    <x-core-help field="address" />
    <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.street') }}</span><input name="street" value="{{ old('street', $subject->street) }}" maxlength="200" placeholder="{{ __('admin.person.street_example') }}" @required($addressRequired) autocomplete="street-address" class="{{ $input }}"></label>
    <div class="grid gap-2 sm:grid-cols-3">
        <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.postal_code') }}</span><input name="postal_code" value="{{ old('postal_code', $subject->postal_code) }}" maxlength="16" pattern="[A-Za-z0-9 \-]+" data-message="{{ __('check.postal_code') }}" @required($addressRequired) autocomplete="postal-code" {{ new \Illuminate\View\ComponentAttributeBag(\App\Support\Places\PlaceFields::attributes('code', stored: $stored)) }} class="{{ $input }}"></label>
        <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.city') }}</span><input name="city" value="{{ old('city', $subject->city) }}" maxlength="120" @required($addressRequired) autocomplete="address-level2" {{ new \Illuminate\View\ComponentAttributeBag(\App\Support\Places\PlaceFields::attributes('city', stored: $stored)) }} class="{{ $input }}"></label>
        @if (\App\Support\People\CoreFields::shownInPortal('country'))
            <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('country') }}</span><x-core-help field="country" />
                @include('public.country-select', ['selected' => old('country', $subject->country), 'empty' => '–', 'class' => $input])</label>
        @endif
    </div>
    <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('portal.save') }}</button>
    @include('public.places-script')
</form>
