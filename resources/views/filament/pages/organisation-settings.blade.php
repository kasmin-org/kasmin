<x-filament-panels::page>
    {{-- The search field above the form comes from the render hook of the settings pages (SettingsSearch, 02e). --}}
    {{-- N5: the switches at the top take effect at once; every section below has its own "Save" (Enter saves all of them). --}}
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
    </form>
</x-filament-panels::page>
