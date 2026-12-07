{{-- Package 16 (4b): the button "Guide" at the top right of every page of the area Accounting (AccountingGuide). --}}
<x-filament::button tag="a" :href="$url" target="_blank" rel="noopener" color="gray" icon="heroicon-o-book-open" data-guide-button>
    {{ __('admin.help.guide') }}
</x-filament::button>
