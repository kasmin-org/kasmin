{{-- A labelled text field of the installer, with what is wrong with it right below. --}}
@props(['name', 'label', 'value' => '', 'hint' => null, 'error' => null, 'hintId' => null])
<div>
    <label for="{{ $name }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
    <input {{ $attributes->merge(['type' => 'text', 'class' => 'ki-input']) }} name="{{ $name }}" id="{{ $name }}" value="{{ $value }}" @if ($error !== null) aria-invalid="true" @endif aria-describedby="{{ $name }}-error {{ $name }}-hint">
    <x-install.error :name="$name" :text="$error" />
    @if ($hint !== null)<span class="ki-hint mt-1 block text-sm" id="{{ $name }}-hint">{{ $hint }}</span>@endif
    {{ $slot }}
</div>
