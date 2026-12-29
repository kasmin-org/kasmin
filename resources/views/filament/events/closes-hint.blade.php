{{-- Below "Registration closes" (41): what an empty field means, and a warning when it is after the start of the event. It never stops saving. --}}
{{ __('admin.event.closes_hint') }}
<span role="status">
    @if ($late)
        <span data-closes-late style="display:flex;gap:.35rem;margin-top:.25rem;color:var(--kasmin-warn);font-weight:600">
            <x-filament::icon icon="heroicon-m-exclamation-triangle" style="width:1.25rem;height:1.25rem;flex:none" />
            <span>{{ __('admin.event.closes_late') }}</span>
        </span>
    @endif
</span>
