{{-- A question on a custom field is asked like a question of its type. --}}
@php($field = $field->asAsked())
@php($name = 'values['.$field->key.']')
@php($value = $values[$field->key] ?? null)
@php($id = 'f_'.$field->key)
{{-- The message stands below the question; the field names it (aria-describedby) and is marked while it is wrong. --}}
@php($ariaInvalid = $errors->has('values.'.$field->key))
@php($offered = $field->takesChoices() ? \App\Support\Fields\Choices::offered($field->choices, $value) : collect())
{{-- What is chosen from several entries is a group with the question as its heading, everything else a field with a label. --}}
@php($group = match ($field->type) { 'choice' => $field->isMultiple() ? 'group' : ($offered->count() > 5 ? null : 'radiogroup'), 'consent' => 'radiogroup', default => null })
<div id="q_{{ $field->key }}" class="rounded-xl border border-kasmin-line p-4">
    @if ($group)
        <fieldset role="{{ $group }}" aria-describedby="{{ $field->helpText() ? $id.'-help ' : '' }}{{ $id }}-error" @if ($group === 'radiogroup' && $field->required) aria-required="true" @endif @if ($group === 'radiogroup' && $ariaInvalid) aria-invalid="true" @endif>
        <legend class="mb-1 block font-medium">{{ $field->labelText() }}@if ($field->required)<x-required-mark />@endif</legend>
    @else
        <label for="{{ $id }}" class="mb-1 block font-medium">{{ $field->labelText() }}@if ($field->required)<x-required-mark />@endif</label>
    @endif
    @if ($field->helpText())<p id="{{ $id }}-help" class="mb-2 text-sm text-kasmin-muted">{{ $field->helpText() }}</p>@endif
    @switch($field->type)
        @case('choice')
            @include('portal.forms.choices', ['texts' => 'texts['.$field->key.']', 'label' => $field->labelText(), 'choices' => $offered, 'answer' => $value, 'typed' => old('texts.'.$field->key), 'multiple' => $field->isMultiple(), 'required' => $field->required, 'invalid' => $ariaInvalid])
            @break
        @case(\App\Support\Forms\YearSinceBirth::TYPE)
            {{-- The choices of the field, then the years from this year back to the birth year, with the age then. --}}
            @include('portal.forms.choices', ['texts' => 'texts['.$field->key.']', 'label' => $field->labelText(), 'choices' => $offered, 'answer' => $value, 'typed' => old('texts.'.$field->key), 'multiple' => false, 'required' => $field->required, 'invalid' => $ariaInvalid,
                'years' => \App\Support\Forms\YearSinceBirth::options($field->choices, $child ?? null, $value)])
            @break
        @case('consent')
            <div class="flex gap-6">
                @foreach (['yes', 'no'] as $answer)
                    <label class="flex min-h-11 items-center gap-3 py-1"><input type="radio" name="{{ $name }}" value="{{ $answer }}" @checked($value === $answer) aria-describedby="{{ $id }}-error" class="h-5 w-5 shrink-0 accent-kasmin-600"> {{ __('forms.'.$answer) }}</label>
                @endforeach
            </div>
            @break
        @case('number')
            <input id="{{ $id }}" name="{{ $name }}" type="number" @required($field->required) aria-describedby="{{ $id }}-error" @if ($ariaInvalid) aria-invalid="true" @endif step="any" inputmode="decimal" @if (filled($field->options['min'] ?? null)) min="{{ $field->options['min'] }}" @endif @if (filled($field->options['max'] ?? null)) max="{{ $field->options['max'] }}" @endif value="{{ is_scalar($value) ? $value : '' }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
            @break
        @case('date')
            <x-date-input :id="$id" :name="$name" :label="$field->labelText()" :required="$field->required" :value="$value" :min="$field->options['min'] ?? null" :max="$field->options['max'] ?? null" :aria-describedby="$id.'-error'" :aria-invalid="$ariaInvalid ? 'true' : null" />
            @break
        @default
            @if ($field->isMultiline())
                <textarea id="{{ $id }}" name="{{ $name }}" rows="3" maxlength="5000" @required($field->required) aria-describedby="{{ $id }}-error" @if ($ariaInvalid) aria-invalid="true" @endif class="w-full rounded-lg border border-kasmin-field px-3 py-2">{{ is_string($value) ? $value : '' }}</textarea>
                @break
            @endif
            <input id="{{ $id }}" name="{{ $name }}" @required($field->required) aria-describedby="{{ $id }}-error" @if ($ariaInvalid) aria-invalid="true" @endif type="{{ $field->type === 'email' ? 'email' : ($field->type === 'phone' ? 'tel' : 'text') }}" value="{{ is_string($value) ? $value : '' }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
    @endswitch
    @include('public.field-error', ['id' => $id, 'keys' => ['values.'.$field->key]])
    @if ($group)</fieldset>@endif
</div>
