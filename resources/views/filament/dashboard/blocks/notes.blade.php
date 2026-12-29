@if ($mayChange)
    {{-- Saved a second after the last key and when the field is left; kasminNote in resources/js/dashboard.js. --}}
    <div x-data="kasminNote(@js(['text' => $text, 'seen' => \App\Support\Dashboard\Dashboards::version($text)]))">
        <textarea class="kasmin-note" rows="6" maxlength="{{ \App\Support\Dashboard\BlockTypes::MAX_NOTE }}" aria-label="{{ __('dashboard.fields.text') }}" placeholder="{{ __('dashboard.empty.notes') }}"
                  x-ref="note" x-on:input="state = ''" x-on:input.debounce.1000ms="save()" x-on:change="save()" wire:ignore>{{ $text }}</textarea>
        <div class="kasmin-note-newer" role="alert" x-show="newer !== null" x-cloak>
            <p>{{ __('dashboard.note_changed') }}</p>
            <blockquote x-text="newer || @js(__('dashboard.note_empty'))"></blockquote>
            <div class="kasmin-area-actions">
            <x-filament::button size="sm" x-on:click="keep()">{{ __('dashboard.note_keep') }}</x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="take()">{{ __('dashboard.note_take') }}</x-filament::button>
            </div>
        </div>
        <p class="kasmin-block-small" role="status"><span x-show="state === 'saved'" x-cloak>{{ __('dashboard.saved') }}</span><span x-show="state === 'gone'" x-cloak>{{ __('dashboard.note_gone') }}</span></p>
    </div>
@elseif ($text !== '')
    <p style="white-space:pre-line">{{ $text }}</p>
@else
    <p class="kasmin-block-none">{{ __('dashboard.empty.general') }}</p>
@endif
