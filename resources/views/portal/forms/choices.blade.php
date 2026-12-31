{{--
    The choices of a question or of a custom field. One of up to five stands open to choose from, of more it is a list; several are ticked. The text a choice asks
    for stands right below it. Without JavaScript every text field is there, and the server refuses a text without its choice;
    resources/js/choice-page.js shows only the one of what is chosen.
    $id, $name; $texts: the name of the texts; $label: of the question; $choices: to offer (Choices::offered()); $answer: the one so far; $typed: texts typed before (id => text), else null;
    $multiple, $required, $invalid. $years: the list of a year since birth instead (YearSinceBirth::options()).
--}}
@php($chosen = array_column(\App\Support\Fields\Choices::entries($answer), 'option'))
@php($written = is_array($typed ?? null) ? $typed : array_column(\App\Support\Fields\Choices::entries($answer), 'text', 'option'))
@php($asList = isset($years) || (! $multiple && $choices->count() > 5))
<div data-choices class="space-y-1">
    @if ($asList)
        <select id="{{ $id }}" name="{{ $name }}" @required($required) aria-describedby="{{ $id }}-error" @if ($invalid) aria-invalid="true" @endif class="w-full rounded-lg border border-kasmin-field bg-white px-3 py-3">
            <option value="">–</option>
            @isset($years)
                @php($picked = \App\Support\Forms\YearSinceBirth::chosen($answer))
                @foreach ($years as $key => $text)<option value="{{ $key }}" @selected($picked === (string) $key)>{{ $text }}</option>@endforeach
            @else
                @foreach ($choices as $choice)<option value="{{ $choice->id }}" @selected(in_array($choice->id, $chosen, true))>{{ $choice->active ? $choice->label : __('fields.retired_label', ['choice' => $choice->label]) }}</option>@endforeach
            @endisset
        </select>
    @endif
    @foreach ($choices as $choice)
        @unless ($asList)
            <label class="flex min-h-11 items-center gap-3 py-1"><input type="{{ $multiple ? 'checkbox' : 'radio' }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" value="{{ $choice->id }}" @checked(in_array($choice->id, $chosen, true)) aria-describedby="{{ $id }}-error" @if ($multiple && $invalid) aria-invalid="true" @endif class="h-5 w-5 shrink-0 accent-kasmin-600"> <span>{{ $choice->active ? $choice->label : __('fields.retired_label', ['choice' => $choice->label]) }}</span></label>
        @endunless
        @if (\App\Support\Fields\Choices::asksText($choice, $answer))
            <div data-choice-text="{{ isset($years) ? \App\Support\Forms\YearSinceBirth::choice($choice->id) : $choice->id }}" @unless ($asList) class="pb-2 ps-8" @endunless>
                @if ($asList)<label for="{{ $id }}_{{ $choice->id }}" class="mb-1 mt-2 block text-sm font-medium">{{ $choice->label }}</label>@endif
                <textarea id="{{ $id }}_{{ $choice->id }}" name="{{ $texts }}[{{ $choice->id }}]" rows="2" maxlength="{{ \App\Support\Fields\Choices::MAX_TEXT }}" aria-label="{{ $label }}: {{ __('fields.text_for', ['choice' => $choice->label]) }}" aria-describedby="{{ $id }}-error" class="w-full rounded-lg border border-kasmin-field px-3 py-2">{{ is_scalar($written[$choice->id] ?? null) ? $written[$choice->id] : '' }}</textarea>
            </div>
        @endif
    @endforeach
    {{-- A choice that may stay empty can be taken back; "no answer" is not "none". --}}
    @if (! $asList && ! $multiple && ! $required)
        <label class="flex min-h-11 items-center gap-3 py-1 text-kasmin-muted"><input type="radio" name="{{ $name }}" value="" @checked($chosen === []) class="h-5 w-5 shrink-0 accent-kasmin-600"> <span>{{ __('fields.no_answer') }}</span></label>
    @endif
</div>
@once
    @vite('resources/js/choice-page.js')
@endonce
