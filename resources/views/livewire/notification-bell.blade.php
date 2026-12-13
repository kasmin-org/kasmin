<div x-data="{ open: false }" class="relative" @if ($polling) wire:poll.{{ $seconds }}s @endif @keydown.escape.window="open = false">
    <button type="button" class="relative flex min-h-11 min-w-11 items-center justify-center rounded-lg p-2 text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/5"
            aria-label="{{ trans_choice('letters.bell.label', $unread, ['count' => $unread]) }}" :aria-expanded="open"
            x-on:click="open = ! open; if (open && {{ $unread }} > 0) { $wire.markRead() }">
        <x-filament::icon icon="heroicon-o-bell" class="h-6 w-6" />
        @if ($unread > 0)
            <span class="absolute -right-0.5 -top-0.5 rounded-full px-1.5 text-xs font-semibold text-white" style="background:#dc2626;min-width:1.1rem;text-align:center">{{ $unread }}</span>
        @endif
    </button>
    <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition
         class="absolute right-0 z-50 mt-2 rounded-xl bg-white p-3 text-sm shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
         style="width:min(22rem,calc(100vw - 2rem))">
        <p class="mb-2 font-semibold">{{ __('mail.notifications') }}</p>
        <ul style="display:grid;gap:.4rem">
            @forelse ($items as $item)
                <li wire:key="bell-{{ $item->id }}" style="overflow-wrap:anywhere">
                    <span style="opacity:.7">{{ $item->created_at->isoFormat('L LT') }}</span><br>
                    @if ($item->url)<a class="underline" href="{{ $item->url }}">{{ $item->summary }}</a>@else{{ $item->summary }}@endif
                    @if ($item->read_at === null)<span class="sr-only">{{ __('letters.bell.new') }}</span>@endif
                    @if ($item->topic === \App\Support\Finance\BankImportNotice::TOPIC)
                        <button type="button" class="ms-1 rounded px-1.5 text-xs font-semibold ring-1 ring-gray-950/10 hover:bg-gray-100 dark:ring-white/20 dark:hover:bg-white/5"
                                wire:click="dismiss({{ $item->id }})" wire:loading.attr="disabled" aria-label="{{ __('accounting.bank.bell_done_label', ['summary' => $item->summary]) }}">{{ __('accounting.bank.bell_done') }}</button>
                    @endif
                </li>
            @empty
                <li style="opacity:.7">{{ __('letters.bell.empty') }}</li>
            @endforelse
        </ul>
        @if ($all)
            <a class="mt-3 block underline" href="{{ $all }}">{{ __('letters.bell.all') }}</a>
        @endif
    </div>
</div>
