{{-- Everything the mouse can do, for the keyboard, touch and screen readers. On a phone the blocks stand in one column: only up and down. --}}
<x-filament::dropdown placement="bottom-end" width="xs" class="kasmin-block-menu">
    <x-slot name="trigger">
        <button type="button" id="menu-{{ $area }}-{{ $block->id }}" class="kasmin-block-icon" aria-label="{{ __('dashboard.menu', ['name' => $b['heading']]) }}" title="{{ __('dashboard.menu_short') }}"><x-filament::icon icon="heroicon-m-ellipsis-vertical" class="h-5 w-5" /></button>
    </x-slot>
    @if ($b['hidden'] !== 'right')
        <x-filament::dropdown.list>
            <x-filament::dropdown.list.item icon="heroicon-m-cog-6-tooth" wire:click="mountAction('configureBlock', { area: '{{ $area }}', id: '{{ $block->id }}' })" x-on:click="close" data-do="configure">{{ __('dashboard.configure') }}</x-filament::dropdown.list.item>
        </x-filament::dropdown.list>
    @endif
    <x-filament::dropdown.list class="kasmin-only-wide">
        @foreach (['up' => 'arrow-up', 'down' => 'arrow-down', 'left' => 'arrow-left', 'right' => 'arrow-right', 'wider' => 'arrows-right-left', 'narrower' => 'minus', 'higher' => 'arrows-up-down', 'lower' => 'minus'] as $do => $icon)
            <x-filament::dropdown.list.item :icon="'heroicon-m-'.$icon" x-on:click="step('{{ $block->id }}', '{{ $do }}')" data-do="{{ $do }}">{{ __('dashboard.do.'.$do) }}</x-filament::dropdown.list.item>
        @endforeach
        @unless ($block->fit)
            <x-filament::dropdown.list.item icon="heroicon-m-arrows-pointing-in" x-on:click="step('{{ $block->id }}', 'fit')" data-do="fit">{{ __('dashboard.do.fit') }}</x-filament::dropdown.list.item>
        @endunless
    </x-filament::dropdown.list>
    <x-filament::dropdown.list class="kasmin-only-narrow">
        <x-filament::dropdown.list.item icon="heroicon-m-arrow-up" x-on:click="step('{{ $block->id }}', 'earlier')" data-do="earlier">{{ __('dashboard.do.up') }}</x-filament::dropdown.list.item>
        <x-filament::dropdown.list.item icon="heroicon-m-arrow-down" x-on:click="step('{{ $block->id }}', 'later')" data-do="later">{{ __('dashboard.do.down') }}</x-filament::dropdown.list.item>
    </x-filament::dropdown.list>
    <x-filament::dropdown.list>
        <x-filament::dropdown.list.item icon="heroicon-m-trash" color="danger" wire:click="removeBlock('{{ $area }}', '{{ $block->id }}')" x-on:click="close" data-do="remove">{{ __('dashboard.remove') }}</x-filament::dropdown.list.item>
    </x-filament::dropdown.list>
</x-filament::dropdown>
