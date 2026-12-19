{{-- The own help text of a fixed field (N11, S6), below its label wherever the portal or a public form asks for it; nothing without one. --}}
@props(['field'])
@php($help = \App\Support\People\CoreFields::help($field))
@if ($help !== null)<p id="{{ $field }}-help" {{ $attributes->class('mb-1 text-sm text-kasmin-muted') }} data-core-help="{{ $field }}">{{ $help }}</p>@endif
