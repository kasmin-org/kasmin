{{--
    A tick of a public form (G2, G9, G33): the whole row can be tapped (at least 44 px high), the box is 20 px, a required
    tick has the red star and its own message below it. $name, $text; $required: the message when it is left empty, or null
    when it is optional. $html: $text is HTML (escaped by the caller), e.g. with the link to the privacy policy.
--}}
<div>
    <label class="flex min-h-11 items-start gap-3 py-1 text-sm"><input id="{{ $name }}" type="checkbox" name="{{ $name }}" value="1" @if ($required !== null) required data-required-message="{{ $required }}" @endif aria-describedby="{{ $name }}-error" @error($name) aria-invalid="true" @enderror class="mt-0.5 h-5 w-5 shrink-0 accent-kasmin-600" @checked(old($name))> <span>@if ($html ?? false){!! $text !!}@else{{ $text }}@endif @if ($required !== null)<x-required-mark />@endif</span></label>
    @include('public.field-error', ['id' => $name, 'keys' => $name])
</div>
