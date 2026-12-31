{{-- Custom fields of a person in the portal: shown or changed as set per field, under the headings of their sections. Needs $subject. --}}
@php($fieldItems = app(\App\Support\People\PortalFields::class)->for($subject))
@if ($fieldItems !== [])
    <section class="mb-6" data-portal-fields>
        @php($editable = collect($fieldItems)->contains('editable', true))
        @if ($editable)<form method="post" action="{{ route('portal.fields.save', $subject->public_id) }}" class="space-y-3">@csrf @endif
        @php($heading = null)
        @foreach ($fieldItems as $item)
            @if ($item['section'] !== $heading)
                @php($heading = $item['section'])
                <h2 class="mb-2 mt-4 text-lg font-semibold first:mt-0" data-field-section>{{ $heading }}</h2>
            @endif
            @php($f = $item['field'])
            @php($id = 'pf_'.$f->id)
            <div class="rounded-xl border border-kasmin-line p-4">
                @if (! $item['editable'])
                    <p class="text-sm text-kasmin-muted">{{ $f->name }}</p>
                    <p class="font-medium" data-field-value="{{ $f->id }}">{{ $item['text'] !== '' ? $item['text'] : '–' }}</p>
                @else
                    @php($old = old('fields.'.$f->id, $item['value']))
                    @php($invalid = $errors->has('fields.'.$f->id))
                    {{-- The same choices as in the questions of forms: what was sent before stands there as ids, the texts beside it. --}}
                    @php($answer = $f->takesChoices() && session()->hasOldInput() ? \App\Support\Fields\Choices::fromPage($f->choices, $old, old('field_texts.'.$f->id)) : $old)
                    @php($offered = $f->takesChoices() ? \App\Support\Fields\Choices::offered($f->choices, $item['value']) : collect())
                    @php($group = $f->takesChoices() && ($f->isMultiple() || $offered->count() <= 5))
                    @if ($group)
                        <fieldset role="{{ $f->isMultiple() ? 'group' : 'radiogroup' }}" aria-describedby="{{ $f->help ? $id.'-help ' : '' }}{{ $id }}-error" @if (! $f->isMultiple() && $f->required) aria-required="true" @endif @if (! $f->isMultiple() && $invalid) aria-invalid="true" @endif>
                        <legend class="mb-1 block font-medium">{{ $f->name }}@if ($f->required)<x-required-mark />@endif</legend>
                    @else
                        <label for="{{ $id }}" class="mb-1 block font-medium">{{ $f->name }}@if ($f->required)<x-required-mark />@endif</label>
                    @endif
                    @if ($f->help)<p id="{{ $id }}-help" class="mb-2 text-sm text-kasmin-muted">{{ $f->help }}</p>@endif
                    @switch($f->type)
                        @case('choice')
                            <input type="hidden" name="fields[{{ $f->id }}]" value="">
                            @include('portal.forms.choices', ['name' => 'fields['.$f->id.']', 'texts' => 'field_texts['.$f->id.']', 'label' => $f->name, 'choices' => $offered, 'answer' => $answer, 'typed' => old('field_texts.'.$f->id), 'multiple' => $f->isMultiple(), 'required' => $f->required])
                            @break
                        @case('date')
                            @if ($f->fillsItself() && filled($item['value']))<input type="hidden" name="fields_filled[]" value="{{ $f->id }}">@endif
                            <x-date-input :id="$id" :name="'fields['.$f->id.']'" :label="$f->name" :required="$f->required" :value="$old" :aria-describedby="$id.'-error'" :aria-invalid="$invalid ? 'true' : null" />
                            @break
                        @case('number')
                            <input id="{{ $id }}" inputmode="decimal" name="fields[{{ $f->id }}]" data-check="decimal" @required($f->required) aria-describedby="{{ $id }}-error" @if ($invalid) aria-invalid="true" @endif value="{{ is_scalar($old) ? $old : '' }}" maxlength="30" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
                            @break
                        @default
                            <input id="{{ $id }}" name="fields[{{ $f->id }}]" @required($f->required) aria-describedby="{{ $id }}-error" @if ($invalid) aria-invalid="true" @endif value="{{ is_scalar($old) ? $old : '' }}" maxlength="255" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
                    @endswitch
                    @include('public.field-error', ['id' => $id, 'keys' => 'fields.'.$f->id])
                    @if ($group)</fieldset>@endif
                @endif
            </div>
        @endforeach
        @if ($editable)
            <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('portal.save') }}</button>
        </form>
        @endif
    </section>
@endif
