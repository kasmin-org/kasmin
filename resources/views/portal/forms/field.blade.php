{{-- A question on a custom field is asked like a question of its type (V8). --}}
@php($field = $field->asAsked())
@php($name = 'values['.$field->key.']')
@php($value = $values[$field->key] ?? null)
@php($id = 'f_'.$field->key)
{{-- G2: the message stands below the question; the field names it (aria-describedby) and is marked while it is wrong. --}}
@php($ariaInvalid = $errors->has('values.'.$field->key) || $errors->has('values.'.$field->key.'.person'))
@php($offered = $field->takesChoices() ? \App\Support\Fields\Choices::offered($field->choices, $value) : collect())
{{-- What is chosen from several entries is a group with the question as its heading, everything else a field with a label. --}}
@php($group = match ($field->type) { 'choice' => $field->isMultiple() ? 'group' : ($offered->count() > 5 ? null : 'radiogroup'), 'consent' => 'radiogroup', 'repeater' => 'group', default => null })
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
            {{-- The choices of the field, then the years from this year back to the birth year, with the age then (package 02c). --}}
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
        @case('person')
            @php($ref = is_array($value) ? $value : [])
            @php($free = empty($ref['person']) && ! empty($ref['name']))
            <select id="{{ $id }}" name="{{ $name }}[person]" aria-describedby="{{ $id }}-error" @if ($ariaInvalid) aria-invalid="true" @endif class="w-full rounded-lg border border-kasmin-field px-3 py-3" onchange="document.getElementById('{{ $id }}_other').style.display=this.value==='{{ \App\Support\Forms\Forms::OTHER_PERSON }}'?'':'none';var n=document.getElementById('{{ $id }}_number'),v=this.selectedOptions[0].dataset.number;if(n&&v&&!n.value)n.value=v;">
                <option value="">–</option>
                @foreach ($persons[$field->key] ?? [] as $option)<option value="{{ $option['id'] }}" data-number="{{ $option['number'] }}" @selected(($ref['person'] ?? null) === $option['id'])>{{ $option['name'] }}</option>@endforeach
                <option value="{{ \App\Support\Forms\Forms::OTHER_PERSON }}" @selected($free)>{{ __('forms.other_person') }}</option>
            </select>
            {{-- Hidden by a style, not by "hidden": Tailwind hides that with "!important" in a layer, which the rule for browsers without JavaScript cannot overrule. --}}
            <noscript><style>#{{ $id }}_other { display: block !important }</style></noscript>
            <input id="{{ $id }}_other" @unless ($free) style="display:none" @endunless name="other[{{ $field->key }}]" value="{{ $free ? $ref['name'] : '' }}" maxlength="200" placeholder="{{ __('forms.other_person_name') }}" aria-label="{{ $field->labelText() }}: {{ __('forms.other_person_name') }}" class="mt-2 w-full rounded-lg border border-kasmin-field px-3 py-3">
            @if ($field->options['number'] ?? false)<input id="{{ $id }}_number" name="{{ $name }}[number]" value="{{ $ref['number'] ?? '' }}" maxlength="60" placeholder="{{ __('forms.person_number') }}" aria-label="{{ $field->labelText() }}: {{ __('forms.person_number') }}" class="mt-2 w-full rounded-lg border border-kasmin-field px-3 py-3">@error('values.'.$field->key.'.number')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror @endif
            @break
        @case('number')
            <input id="{{ $id }}" name="{{ $name }}" type="number" aria-describedby="{{ $id }}-error" @if ($ariaInvalid) aria-invalid="true" @endif step="any" inputmode="decimal" @if (filled($field->options['min'] ?? null)) min="{{ $field->options['min'] }}" @endif @if (filled($field->options['max'] ?? null)) max="{{ $field->options['max'] }}" @endif value="{{ is_scalar($value) ? $value : '' }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
            @break
        @case('date')
            <x-date-input :id="$id" :name="$name" :label="$field->labelText()" :value="$value" :min="$field->options['min'] ?? null" :max="$field->options['max'] ?? null" :aria-describedby="$id.'-error'" :aria-invalid="$ariaInvalid ? 'true' : null" />
            @break
        @case('repeater')
            @php($rows = array_values((array) $value))
            @for ($i = 0; $i < max(count($rows) + 1, 2); $i++)
                <div class="mb-2 grid gap-2 sm:grid-cols-{{ max(1, count($field->subFields())) }}">
                    @foreach ($field->subFields() as $sub)
                        <input name="{{ $name }}[{{ $i }}][{{ $sub }}]" value="{{ $rows[$i][$sub] ?? '' }}" placeholder="{{ $field->subFieldLabel($sub) }}" aria-label="{{ $field->subFieldLabel($sub) }}" class="w-full rounded-lg border border-kasmin-field px-3 py-2">
                    @endforeach
                </div>
            @endfor
            @break
        @default
            @if ($field->isMultiline())
                <textarea id="{{ $id }}" name="{{ $name }}" rows="3" maxlength="5000" aria-describedby="{{ $id }}-error" @if ($ariaInvalid) aria-invalid="true" @endif class="w-full rounded-lg border border-kasmin-field px-3 py-2">{{ is_string($value) ? $value : '' }}</textarea>
                @break
            @endif
            <input id="{{ $id }}" name="{{ $name }}" aria-describedby="{{ $id }}-error" @if ($ariaInvalid) aria-invalid="true" @endif type="{{ $field->type === 'email' ? 'email' : ($field->type === 'phone' ? 'tel' : 'text') }}" value="{{ is_string($value) ? $value : '' }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
    @endswitch
    @include('public.field-error', ['id' => $id, 'keys' => ['values.'.$field->key.'.person', 'values.'.$field->key]])
    @if ($group)</fieldset>@endif
</div>
