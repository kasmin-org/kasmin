{{-- A country (N3): only valid ISO 3166-1 codes, "AT – Austria", in the language of the installation. A stored code that is
     not valid stays selectable, so that saving the form shows the error instead of losing the value. --}}
@php($countries = \App\Support\Countries::options())
@php($selected = \App\Support\Countries::normalise($selected ?? null))
<select name="country" autocomplete="country" class="{{ $class }}">
    <option value="">{{ $empty }}</option>
    @if ($selected !== null && ! isset($countries[$selected]))<option value="{{ $selected }}" selected>{{ $selected }}</option>@endif
    @foreach ($countries as $code => $label)
        <option value="{{ $code }}" @selected($selected === $code)>{{ $label }}</option>
    @endforeach
</select>
