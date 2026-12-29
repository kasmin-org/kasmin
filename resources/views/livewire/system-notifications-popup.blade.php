{{-- The button names its goal, the second link is small; on the dashboard the dismissed ones can be shown again.
     Dimmed by grey text and a dashed border, not by opacity – the text keeps its contrast (also dark). --}}
{{-- In full only on the dashboard; on every other page one compact line ("3 system notices open")
     that opens the cards, so that the content of the page is on the first screen, also on phones. --}}
@php
    $compact = ! $dashboard && $items->isNotEmpty();
    $level = $items->contains('level', 'danger') ? 'danger' : ($items->contains('level', 'warning') ? 'warning' : 'info');
@endphp
<div data-system-notifications x-data="{ open: false }">
    @if ($inBlock && $items->isEmpty())<p class="kasmin-block-none">{{ __('dashboard.no_notices') }}</p>@endif
    @if ($compact)
        <div role="status" data-system-notifications-compact class="mx-4 mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl px-4 py-2 text-sm"
             style="{{ $level === 'danger' ? 'background:#fde2e2;color:#8a1c1c' : ($level === 'warning' ? 'background:#fdf0d5;color:#7a4b00' : 'background:#dcf1dd;color:#14501c') }}">
            <span class="font-semibold">{{ trans_choice('system.notifications.compact', $items->count(), ['count' => $items->count()]) }}</span>
            <button type="button" class="underline" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="kasmin-system-notifications-cards"
                    x-text="open ? @js(__('system.notifications.compact_hide')) : @js(__('system.notifications.compact_show'))">{{ __('system.notifications.compact_show') }}</button>
            <a href="{{ \App\Filament\Pages\SystemStatusPage::getUrl() }}" class="underline">{{ __('system.notifications.compact_status') }} →</a>
        </div>
    @endif
    <div id="kasmin-system-notifications-cards" @if ($compact) x-cloak x-show="open" @endif>
    @foreach ($items as $n)
        <div wire:key="sn-{{ $n->id }}" role="alert" data-system-notification="{{ $n->key }}" class="mx-4 mt-3 flex flex-wrap items-start justify-between gap-3 rounded-xl p-4 text-sm shadow-sm"
             style="{{ $n->level === 'danger' ? 'background:#fde2e2;color:#8a1c1c' : ($n->level === 'warning' ? 'background:#fdf0d5;color:#7a4b00' : 'background:#dcf1dd;color:#14501c') }}">
            <div class="min-w-0">
                <p class="font-semibold">{{ $n->text('title') }}</p>
                <p style="white-space:pre-line">{{ $n->text('message') }}</p>
                @include('livewire.system-notification-links', ['notification' => $n])
            </div>
            <button type="button" wire:click="dismiss({{ $n->id }})" wire:loading.attr="disabled" class="rounded-lg border px-3 py-1 font-medium" data-dismiss>{{ __('system.notifications.dismiss') }}</button>
        </div>
    @endforeach
    </div>
    @if ($dashboard && $hidden->isNotEmpty())
        <div class="mx-4 mt-3 text-sm" data-hidden-notifications>
            <p class="text-gray-700 dark:text-gray-300">{{ trans_choice('system.notifications.hidden', $hidden->count(), ['count' => $hidden->count()]) }} –
                <button type="button" wire:click="toggleHidden" class="underline" aria-expanded="{{ $showHidden ? 'true' : 'false' }}" data-show-hidden>{{ $showHidden ? __('system.notifications.hide_list') : __('system.notifications.show') }}</button></p>
            @if ($showHidden)
                @foreach ($hidden as $n)
                    <div wire:key="sn-hidden-{{ $n->id }}" data-hidden-notification="{{ $n->key }}" class="mt-2 flex flex-wrap items-start justify-between gap-3 rounded-xl border border-dashed p-3 text-gray-700 dark:text-gray-300"
                         style="border-color:rgba(128,128,128,.6)">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $n->text('title') }} <span class="font-normal">({{ __('system.notifications.is_hidden') }})</span></p>
                            <p style="white-space:pre-line">{{ $n->text('message') }}</p>
                            @include('livewire.system-notification-links', ['notification' => $n])
                        </div>
                        <button type="button" wire:click="restore({{ $n->id }})" wire:loading.attr="disabled" class="rounded-lg border px-3 py-1 font-medium" data-restore>{{ __('system.notifications.restore') }}</button>
                    </div>
                @endforeach
            @endif
        </div>
    @endif
</div>
