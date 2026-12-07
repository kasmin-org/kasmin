{{-- SN01; package 16: the button names its goal, the second link is small; on the dashboard the dismissed ones can be shown again.
     Review of package 16: dimmed by grey text and a dashed border, not by opacity – the text keeps its contrast (also dark). --}}
<div data-system-notifications>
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
