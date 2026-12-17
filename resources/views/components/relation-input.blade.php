{{--
    Relation of an emergency contact (0.44 item 11, package 02c): suggestions plus free text. A native <datalist> offers the
    suggestions without JavaScript; any other text can be typed.
--}}
@props(['name', 'value' => '', 'id'])
<input id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" list="{{ $id }}_list" maxlength="60" autocomplete="off"
    placeholder="{{ __('forms.contact_relation') }}" aria-label="{{ __('forms.contact_relation') }}" {{ $attributes->merge(['class' => 'rounded-lg border border-kasmin-field px-3 py-2']) }}>
<datalist id="{{ $id }}_list">
    @foreach (\App\Support\People\Relations::suggestions() as $suggestion)<option value="{{ $suggestion }}"></option>@endforeach
</datalist>
