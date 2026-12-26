{{-- A country: only valid ISO 3166-1 codes, "AT – Austria", in the language of the installation; the usual countries first, then a line
     and all others. The script puts a search in front of it (resources/js/country-select.js); without JavaScript it is a plain list.
     A stored code that is not valid stays selectable, so that saving the form shows the error instead of losing the value.
     $selected, $empty (the text of no country), $class; optional $id. --}}
@php($countries = \App\Support\Countries::options())
@php($first = \App\Support\Countries::first())
@php($selected = \App\Support\Countries::normalise($selected ?? null))
@php($unknown = $selected !== null && ! isset($countries[$selected]))
<select name="country" @isset($id) id="{{ $id }}" @endisset autocomplete="country" class="{{ $class }}" data-country data-first="{{ count($first) + ($unknown ? 1 : 0) }}"
    data-label="{{ __('people.country_search.list') }}" data-none="{{ __('people.country_search.none') }}" data-count="{{ __('people.country_search.count') }}" @error('country') aria-invalid="true" @enderror>
    <option value="">{{ $empty }}</option>
    @if ($unknown)<option value="{{ $selected }}" selected>{{ $selected }}</option>@endif
    @foreach ($countries as $code => $label)
        <option value="{{ $code }}" @selected($selected === $code)>{{ $label }}</option>
        @if ($code === end($first))<hr>@endif
    @endforeach
</select>
@once
    @vite('resources/js/country-select.js')
@endonce
