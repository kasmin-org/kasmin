{{-- The pages of the journal on the reports page: back, a page to choose, on. Excel, CSV and PDF have the whole journal. --}}
<nav class="my-3 flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('statements.journal.pages.label') }}" data-journal-pages>
    <x-filament::button color="gray" size="sm" wire:click="$set('journalPage', {{ $journalPage - 1 }})" :disabled="$journalPage <= 1" icon="heroicon-o-chevron-left">{{ __('statements.journal.pages.previous') }}</x-filament::button>
    <label class="flex items-center gap-2">{{ __('statements.journal.pages.page') }}
        <select wire:model.live="journalPage" class="kasmin-input">@foreach (range(1, $journalPages) as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select>
        {{ __('statements.journal.pages.of', ['pages' => $journalPages]) }}</label>
    <x-filament::button color="gray" size="sm" wire:click="$set('journalPage', {{ $journalPage + 1 }})" :disabled="$journalPage >= $journalPages" icon="heroicon-o-chevron-right" icon-position="after">{{ __('statements.journal.pages.next') }}</x-filament::button>
    <span class="text-gray-500">{{ __('statements.journal.pages.hint') }}</span>
</nav>
