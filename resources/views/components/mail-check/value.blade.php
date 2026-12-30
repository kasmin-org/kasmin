{{-- A value to enter at the DNS provider with its "Copy" button; the parts that are new are marked. --}}
@props(['label', 'value' => null, 'record' => null])
<div {{ $attributes }}>
    <span class="mc-label">{{ $label }}</span>
    <div class="mc-value">
        <code>@if ($record !== null)@foreach ($record->parts as $part) @if ($part['added'])<mark>{{ $part['text'] }}</mark>@else{{ $part['text'] }}@endif @endforeach @else{{ $value }}@endif</code>
        <x-mail-check.copy :value="$record?->value() ?? $value" :what="$label" />
    </div>
</div>
