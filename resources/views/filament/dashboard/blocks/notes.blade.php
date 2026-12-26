@if ($mayChange)
    {{-- Saved a second after the last key and when the field is left. --}}
    <div x-data="{ saved: false, last: @js($text), save(text) { if (text !== this.last) { this.last = text; $wire.saveNote(text).then(() => this.saved = text === this.last); } } }">
        <textarea class="kasmin-note" rows="6" maxlength="{{ \App\Support\Dashboard\BlockTypes::MAX_NOTE }}" aria-label="{{ __('dashboard.fields.text') }}" placeholder="{{ __('dashboard.empty.notes') }}"
                  x-on:input="saved = false" x-on:input.debounce.1000ms="save($el.value)" x-on:change="save($el.value)">{{ $text }}</textarea>
        <p class="kasmin-block-small" role="status"><span x-show="saved" x-cloak>{{ __('dashboard.saved') }}</span></p>
    </div>
@elseif ($text !== '')
    <p style="white-space:pre-line">{{ $text }}</p>
@else
    <p class="kasmin-block-none">{{ __('dashboard.empty.general') }}</p>
@endif
