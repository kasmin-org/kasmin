{{-- One check: icon with its meaning as text, what it is about, what was found, and a button to check again. --}}
@props(['result', 'mode' => 'livewire'])
<div {{ $attributes->class('mc-row') }} data-mail-check="{{ $result->check }}" data-status="{{ $result->status }}" data-code="{{ $result->code }}">
    <x-mail-check.icon :status="$result->status" />
    <span class="mc-title">{{ $result->title() }}</span>
    <div class="mc-body"><x-mail-check.details :result="$result" /></div>
    <div class="mc-action">{{ $slot }}<x-mail-check.button :check="$result->check" :mode="$mode" :what="$result->title()" /></div>
</div>
