{{-- Package 19b: the pages of a section of the accounting as tabs (FinanceMenu), e.g. Payments: incoming and outgoing.
     G21: below the title of the page like normal tabs (render hook before the header widgets), not stuck above it; G23: a number
     says what it counts (tooltip). Links: every tab has its own address; on phones the row scrolls sideways. --}}
<x-filament::tabs :label="__('finance_nav.tabs_label', ['section' => __('finance_nav.sections.'.$menu['section'])])" class="mb-2 overflow-x-auto" data-finance-tabs="{{ $menu['section'] }}">
    @foreach ($menu['tabs'] as $key => $tab)
        <x-filament::tabs.item tag="a" :href="$tab['url']" :active="$key === $menu['active']" :badge="$tab['badge']" :badge-tooltip="$tab['tooltip']" data-finance-tab="{{ $key }}">
            {{ $tab['label'] }}
        </x-filament::tabs.item>
    @endforeach
</x-filament::tabs>
