@if ($form->mailTemplate('thanks') !== null) {{-- N4: with the thank-you mail of the form --}}
    <label class="mb-3 block text-sm" for="summary_{{ $id }}"><span class="mb-1 block font-medium">{{ __('forms.summary') }}</span>
        <select id="summary_{{ $id }}" name="summary" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
            <option value="none">{{ __('forms.summary_none') }}</option>
            <option value="without_numbers" @selected(old('summary') === 'without_numbers')>{{ __('forms.summary_without_numbers') }}</option>
        </select>
        <span class="mt-1 block text-kasmin-muted">{{ __('forms.summary_hint') }}</span>
    </label>
@endif
