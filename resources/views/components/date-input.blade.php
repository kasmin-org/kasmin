@props(['name', 'id' => $name, 'value' => null, 'label' => '', 'birth' => false, 'min' => null, 'max' => null])
{{--
    A date in the portal and the public forms (N11, 33): typed (18.12.2026, 18.12.26, 18122026 …) or picked. A plain text field that
    also works without JavaScript; resources/js/date-page.js adds the calendar. The controller turns the text into 2026-12-18 with
    App\Support\Input\DateText::merge() before it checks it. $birth: a year of two digits is never in the future.
--}}
<span class="date-field" data-date-field data-separator="{{ \App\Support\Input\DateText::separator() }}" data-open="{{ __('dates.open', ['field' => $label]) }}" data-invalid="{{ \App\Support\Input\DateText::message() }}" @if ($birth) data-birth @endif>
    <input type="text" inputmode="numeric" id="{{ $id }}" name="{{ $name }}" value="{{ \App\Support\Input\DateText::show(is_scalar($value) ? (string) $value : null) }}" maxlength="20" placeholder="{{ __('dates.placeholder') }}"
        @if ($min) data-min="{{ $min }}" @endif @if ($max) data-max="{{ $max }}" @endif
        {{ $attributes->merge(['autocomplete' => 'off', 'class' => 'w-full rounded-lg border border-kasmin-field px-3 py-3 pe-12']) }}>
</span>
@once
    @vite('resources/js/date-page.js')
@endonce
