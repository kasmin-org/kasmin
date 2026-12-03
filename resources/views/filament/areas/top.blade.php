{{-- The five areas at the top (B11); on phones they are at the top of the menu instead. The dashboard has no entry
     here (02d): it opens with the logo, so that the areas fit next to the search on every common screen width. --}}
@php($areas = \App\Filament\Support\Areas::visible())
@if ($areas !== [])
    <x-filament::tabs :label="__('admin.areas.label')" class="hidden lg:flex ms-2" data-areas>
        @foreach ($areas as $key => $area)
            <x-filament::tabs.item tag="a" :href="$area['url']" :active="$area['active']" :icon="$area['icon']" data-area="{{ $key }}">
                {{ $area['label'] }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
@endif
