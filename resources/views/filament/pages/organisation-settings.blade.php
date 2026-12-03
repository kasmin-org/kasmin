<x-filament-panels::page>
    {{-- The search field above the form comes from the render hook of the settings pages (SettingsSearch, 02e). --}}
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <x-filament::button type="submit">{{ __('admin.settings.save') }}</x-filament::button>
    </form>
</x-filament-panels::page>
