{{-- What is wrong with a field; empty and hidden as long as nothing is (the script of the page fills it as well). --}}
@props(['name', 'text' => null])
<p class="ki-field-error text-sm" id="{{ $name }}-error" data-field-error="{{ $name }}" @if ($text === null) hidden @endif>{{ $text }}</p>
