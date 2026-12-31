@props(['id', 'name' => '', 'state', 'withDate' => true, 'withTime' => false, 'birth' => false, 'min' => null, 'max' => null, 'disabled' => false, 'readonly' => false,
    'required' => false, 'autofocus' => false, 'valid' => true, 'message' => null, 'input' => null])
{{--
    A date of the administration: type it (18.12.2026, 18.12.26, 18122026 …) or pick it in the calendar of the device.
    Every DatePicker, DateTimePicker and TimePicker uses it (views/vendor/filament-forms), and the pages built with Blade, e.g.
    <x-admin-date id="report-day" :name="__('…')" state="$wire.entangle('day', true)" :message="\App\Support\Input\DateText::message()" />
    Script: resources/js/date-admin.js. $state: the JavaScript that binds the value (2026-12-18). With $message a text that is no
    date is not sent: the message stands below and the page keeps the last date; without it (forms) the server refuses it.
--}}
@php($fixed = $disabled || $readonly)
<div x-data="kasminDate({ state: {{ $state }}, separator: @js(\App\Support\Input\DateText::separator()), withDate: @js($withDate), withTime: @js($withTime), birth: @js($birth), message: @js($message) })" @if ($birth) data-birth @endif
    {{ $attributes->class(['kasmin-date']) }}>
    @if ($withDate)
        <x-filament::input.wrapper :disabled="$fixed" :valid="$valid" class="kasmin-date-day">
            <input x-ref="text" x-model="date" x-on:change="write()" type="text" inputmode="numeric" autocomplete="off" id="{{ $id }}" placeholder="{{ __('dates.placeholder') }}"
                @disabled($disabled) @readonly($readonly) @if ($required) aria-required="true" @endif @if ($autofocus) autofocus @endif
                {{ ($input ?? new \Illuminate\View\ComponentAttributeBag)->class(['fi-input']) }}>
            @unless ($fixed)
                <button type="button" class="kasmin-date-button" x-on:click="open()" aria-label="{{ __('dates.open', ['field' => $name]) }}">{{ \Filament\Support\generate_icon_html('heroicon-o-calendar-days') }}</button>
                <input x-ref="calendar" x-on:change="picked()" type="date" tabindex="-1" aria-hidden="true" class="kasmin-date-calendar" @if ($min) min="{{ substr($min, 0, 10) }}" @endif @if ($max) max="{{ substr($max, 0, 10) }}" @endif>
            @endunless
        </x-filament::input.wrapper>
    @endif
    @if ($withTime)
        <x-filament::input.wrapper :disabled="$fixed" :valid="$valid" class="kasmin-date-time">
            <input x-model="time" x-on:change="write()" type="text" inputmode="numeric" autocomplete="off" placeholder="{{ __('dates.time_placeholder') }}" class="fi-input"
                @if ($withDate) id="{{ $id }}-time" aria-label="{{ __('dates.time', ['field' => $name]) }}" @else id="{{ $id }}" @endif @disabled($disabled) @readonly($readonly)>
        </x-filament::input.wrapper>
    @endif
    @if ($message)<p x-show="problem" x-text="problem" x-cloak role="alert" class="kasmin-date-problem"></p>@endif
</div>
