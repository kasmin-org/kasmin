@props(['name' => 'code', 'id' => 'code', 'value' => null, 'error' => null, 'describedby' => null, 'message' => true, 'script' => true])
{{--
    The field for a code of six characters from a mail (K7M-2QX) – the same one for the login, the sign-up, the installer and saving the key. One
    ordinary field, so pasting, filling in by the browser and screen readers work. resources/js/code-field.js sets the hyphen and takes nothing but
    the code; without JavaScript it stays a text field, and App\Support\Auth\Base32H::code() reads what was typed. The page brings the label.
    $describedby: the id of a hint. $message, $script: false where the page has its own paragraph "<id>-error" or loads the script itself.
--}}
<input type="text" name="{{ $name }}" id="{{ $id }}" value="{{ is_scalar($value) ? \Illuminate\Support\Str::limit((string) $value, 40, '') : '' }}" maxlength="{{ \App\Support\Auth\Base32H::LONGEST_TEXT }}" placeholder="ABC-123"
    inputmode="text" autocomplete="one-time-code" autocapitalize="characters" autocorrect="off" spellcheck="false" aria-describedby="{{ trim($id.'-error '.$describedby) }}" @if ($error !== null) aria-invalid="true" @endif
    data-code-field data-incomplete="{{ __('check.code.incomplete') }}" data-not-found="{{ __('check.code.not_found') }}" {{ $attributes->merge(['class' => 'code-field']) }}>
@if ($message)
    <p id="{{ $id }}-error" class="field-message" data-kind="error" @if ($error === null) hidden @endif>{{ $error }}</p>
@endif
@if ($script)
    @once
        @vite('resources/js/code-field.js')
    @endonce
@endif
