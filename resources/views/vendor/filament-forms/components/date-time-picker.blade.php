{{-- N11 (33): replaces Filament's own picker for every DatePicker, DateTimePicker and TimePicker; rules: App\Filament\Support\DateField. --}}
@php
    $input = $getExtraInputAttributeBag();
    $aria = array_map(fn ($value) => $value === null ? null : html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $getAccessibilityAttributes());
    $fixed = [$isDisabled(), $isReadOnly(), $hasDate(), $hasTime(), $getMinDate(), $getMaxDate()];
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-admin-date
        wire:ignore
        wire:key="{{ $getLivewireKey() }}.{{ md5(serialize($fixed)) }}"
        :attributes="$getExtraAttributeBag()"
        :id="$getId()"
        :name="trim(html_entity_decode(strip_tags((string) $getLabel()), ENT_QUOTES | ENT_HTML5, 'UTF-8'))"
        :state="'$wire.'.$applyStateBindingModifiers('$entangle(\''.$getStatePath().'\')')"
        :with-date="$hasDate()" :with-time="$hasTime()" :birth="$input->has('data-birth-date')" :min="$getMinDate()" :max="$getMaxDate()"
        :disabled="$isDisabled()" :readonly="$isReadOnly()" :required="$isRequired()" :autofocus="$isAutofocused()" :valid="! $errors->has($getStatePath())"
        :input="$input->except(['data-birth-date'])->merge($aria)"
    />
</x-dynamic-component>
