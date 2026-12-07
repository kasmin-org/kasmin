{{-- Package 19b: the pages of a section of the accounting as tabs at the top of each of them (FinanceMenu), e.g. Bank:
     incoming and outgoing payments. Links: every tab has its own address; on phones the row scrolls sideways. --}}
<x-filament::tabs :label="__('finance_nav.tabs_label', ['section' => __('finance_nav.sections.'.$menu['section'])])" class="-mt-2 overflow-x-auto" data-finance-tabs="{{ $menu['section'] }}">
    @foreach ($menu['tabs'] as $key => $tab)
        <x-filament::tabs.item tag="a" :href="$tab['url']" :active="$key === $menu['active']" :badge="$tab['badge']" data-finance-tab="{{ $key }}">
            {{ $tab['label'] }}
        </x-filament::tabs.item>
    @endforeach
</x-filament::tabs>
