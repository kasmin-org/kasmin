@props(['name' => 'password', 'label', 'again', 'min' => 12, 'max' => 200, 'required' => false, 'hint' => null, 'empty' => null, 'inputClass' => 'kasmin-input'])
{{--
    A new password and its repetition, checked while they are typed (resources/js/password-fields.js): how many characters are missing, what is right,
    and what is wrong once a field is left. The repetition shows only when there is something to repeat. The fields are "<name>" and
    "<name>_confirmation" (the rule "confirmed"). $empty: what it means to leave it empty (shown while it is). No maxlength: it would cut off
    a pasted password without a word.
--}}
<div {{ $attributes->merge(['class' => 'space-y-3']) }} data-password-pair data-min="{{ $min }}" data-max="{{ $max }}" @if ($required) data-required @endif data-missing="{{ __('check.password.missing') }}" data-missing-one="{{ __('check.password.missing_one') }}"
    data-long-enough="{{ __('check.password.long_enough') }}" data-too-short="{{ __('check.password.too_short') }}" data-too-long="{{ __('check.password.too_long', ['max' => $max]) }}" data-needed="{{ __('check.password.needed') }}"
    data-same="{{ __('check.password.same') }}" data-different="{{ __('check.password.different') }}" data-repeat="{{ __('check.password.repeat') }}">
    <div>
        <label for="{{ $name }}" class="block font-medium">{{ $label }}</label>
        <input type="password" name="{{ $name }}" id="{{ $name }}" autocomplete="new-password" @if ($required) required @endif class="{{ $inputClass }}" style="display:block;width:100%" aria-describedby="{{ $name }}-error{{ $empty !== null ? ' '.$name.'-empty' : '' }}{{ $hint !== null ? ' '.$name.'-hint' : '' }}" data-password>
        <p id="{{ $name }}-error" class="field-message" hidden></p>
        @if ($empty !== null)<p id="{{ $name }}-empty" class="field-notice mt-2" data-kind="warning" data-password-empty>{{ $empty }}</p>@endif
        @if ($hint !== null)<p id="{{ $name }}-hint" class="field-hint">{{ $hint }}</p>@endif
    </div>
    <div data-password-again-box @unless ($required) hidden @endunless>
        <label for="{{ $name }}_confirmation" class="block font-medium">{{ $again }}</label>
        <input type="password" name="{{ $name }}_confirmation" id="{{ $name }}_confirmation" autocomplete="new-password" class="{{ $inputClass }}" style="display:block;width:100%" data-password-again>
        <p id="{{ $name }}_confirmation-error" class="field-message" hidden></p>
    </div>
</div>
@once
    @vite('resources/js/password-fields.js')
@endonce
