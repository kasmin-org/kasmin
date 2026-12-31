{{--
    A text field of a public form: its label with the red star when it is required, the message below it
    (public.field-error, aria-describedby/aria-invalid). $name, $label, $required; optional $type, $max, $autocomplete, $placeholder, $wrapper,
    $core (the fixed field it asks for: its own help text), $place ("code" or "city": postal code and place offer each other).
--}}
<div @isset($wrapper) class="{{ $wrapper }}" @endisset>
    <label class="block"><span class="mb-1 block text-sm font-medium">{{ $label }}@if ($required)<x-required-mark />@endif</span>@isset($core)<x-core-help :field="$core" />@endisset
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" @required($required) @isset($max) maxlength="{{ $max }}" @endisset value="{{ old($name) }}" @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset @isset($placeholder) placeholder="{{ $placeholder }}" @endisset @if ($name === 'postal_code') pattern="[A-Za-z0-9 \-]+" data-message="{{ __('check.postal_code') }}" @endif @isset($place) {{ new \Illuminate\View\ComponentAttributeBag(\App\Support\Places\PlaceFields::attributes($place)) }} @endisset aria-describedby="{{ $name }}-error" @error($name) aria-invalid="true" @enderror class="w-full rounded-lg border border-kasmin-field px-3 py-3"></label>
    @include('public.field-error', ['id' => $name, 'keys' => $name])
</div>
