{{-- The TXT record of the DKIM key: name and value to copy, and whether the DNS has it. --}}
@props(['result', 'mode' => 'livewire', 'at' => null])
<x-mail-check.styles />
<div {{ $attributes->class('mc') }} data-mail-check="dkim" data-status="{{ $result->status }}" data-code="{{ $result->code }}">
    <div class="mc-body">
        @if ($result->proposal !== null)
            <x-mail-check.value :label="__('mail_check.record_name')" :value="$result->proposal->shortName()" data-record-name />
            <p class="mc-note">{{ __('mail_check.record_name_hint', ['name' => $result->proposal->name]) }}</p>
            <x-mail-check.value :label="__('mail_check.record_value')" :value="$result->proposal->value()" data-proposal />
        @endif
        <div class="mc-row mc-plain">
            <x-mail-check.icon :status="$result->status" />
            <div class="mc-body">
                <x-mail-check.details :result="$result" :records="false" />
                @if ($result->servers !== [])<p class="mc-note">{{ __('mail_check.asked', ['server' => $result->servers[0]]) }}@if ($at !== null), {{ $at }}@endif</p>@endif
            </div>
            <div class="mc-action"><x-mail-check.button check="dkim" :mode="$mode" what="DKIM" /></div>
        </div>
    </div>
</div>
