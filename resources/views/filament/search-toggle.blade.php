{{-- 02d: where the search field does not fit next to the areas, it shrinks to this button (theme.css); a click, Ctrl+K /
     Cmd+K or the Tab key opens the field. Keyboard and screen reader users reach the field itself, so the button is
     only for the mouse and touch. --}}
<x-filament::icon-button
    color="gray"
    icon="heroicon-o-magnifying-glass"
    icon-size="lg"
    :label="__('admin.areas.search')"
    :tooltip="__('admin.areas.search').' (Ctrl+K)'"
    tabindex="-1"
    aria-hidden="true"
    x-data="{}"
    x-on:click="$el.parentElement.querySelector('input[type=search]')?.focus()"
    class="kasmin-search-toggle"
    data-search-toggle
/>
