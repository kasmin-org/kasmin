{{-- The checks for direct delivery as a list. "only": some of them (the DKIM record has a place of its own next to its fields). When port 25 is closed,
     nothing else matters, and the slot (the way out) stands next to it. --}}
@props(['report', 'only' => null, 'mode' => 'livewire'])
@php $rows = array_filter($report->results(), fn ($result) => $report->portOpen() ? $only === null || in_array($result->check, $only, true) : $result->check === 'port'); @endphp
@if ($rows !== [])
    <x-mail-check.styles />
    <div {{ $attributes->class('mc') }} data-mail-checks>
        <div class="mc-list">
            @foreach ($rows as $result)<x-mail-check.row :result="$result" :mode="$mode" wire:key="mail-check-{{ $result->check }}">@if (! $report->portOpen()){{ $slot }}@endif</x-mail-check.row>@endforeach
        </div>
    </div>
@endif
