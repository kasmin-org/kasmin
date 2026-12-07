{{--
    Package 19: editing the chart of accounts. Groups and accounts are sorted by drag and drop (SortableJS, which Filament brings
    along as window.Sortable) at their handle – an account also into another group of its type – or with the arrow buttons, the
    way for the keyboard and for small screens. The handles are hidden from screen readers; the buttons name what they move.
--}}
@php
    $row = 'display:flex;flex-wrap:wrap;align-items:center;gap:.25rem .5rem;padding:.35rem .25rem;border-top:1px solid rgba(128,128,128,.2)';
    $handle = 'cursor:grab;touch-action:none;padding:.1rem .3rem;color:rgba(128,128,128,.9);user-select:none';
    $arrow = 'border:1px solid rgba(128,128,128,.45);border-radius:.4rem;padding:0 .4rem;line-height:1.5rem;min-width:1.8rem;background:transparent';
@endphp
<x-filament-panels::page>
    <x-filament::section>
        <p class="text-sm" data-chart-help>{{ __('chart.edit.help') }}</p>
        <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="onlyActive" data-only-active> {{ __('chart.edit.only_active') }}</label>
    </x-filament::section>

    @foreach ($types as $entry)
        @php($type = $entry['type'])
        <x-filament::section :heading="__('accounting.types.'.$type)" data-chart-type="{{ $type }}">
            <x-slot name="afterHeader">
                {{ ($this->createGroupAction)(['type' => $type]) }}
            </x-slot>
            <div wire:key="groups-{{ $type }}-{{ $entry['groups']->pluck('id')->implode('-') }}"
                x-data
                x-init="window.Sortable && Sortable.create($el, { handle: '[data-group-handle]', draggable: '[data-group-item]', animation: 150,
                    onEnd: () => $wire.dropGroups(@js($type), [...$el.querySelectorAll(':scope > [data-group-item]')].map((n) => Number(n.dataset.groupItem))) })">
                @foreach ($entry['groups'] as $group)
                    <div data-group-item="{{ $group->id }}" wire:key="group-{{ $group->id }}" style="margin-bottom:1rem">
                        <div style="{{ $row }};border-top:none;font-weight:600">
                            <span data-group-handle aria-hidden="true" title="{{ __('chart.edit.drag') }}" style="{{ $handle }}">⠿</span>
                            <h3 style="flex:1 1 10rem;min-width:0;margin:0;font-size:1rem">{{ $group->name }}</h3>
                            <button type="button" style="{{ $arrow }}" wire:click="moveGroup({{ $group->id }}, -1)" aria-label="{{ __('chart.edit.up', ['name' => $group->name]) }}" @disabled($loop->first)>↑</button>
                            <button type="button" style="{{ $arrow }}" wire:click="moveGroup({{ $group->id }}, 1)" aria-label="{{ __('chart.edit.down', ['name' => $group->name]) }}" @disabled($loop->last)>↓</button>
                            {{ ($this->editGroupAction)(['group' => $group->id]) }}
                            {{ ($this->deleteGroupAction)(['group' => $group->id]) }}
                        </div>
                        <ul data-group="{{ $group->id }}" style="list-style:none;margin:0;padding:0;min-height:1.5rem"
                            x-data
                            x-init="window.Sortable && Sortable.create($el, { group: @js('accounts-'.$type), handle: '[data-account-handle]', draggable: '[data-account-item]', animation: 150,
                                onEnd: (e) => $wire.dropAccounts(Number(e.to.dataset.group), [...e.to.querySelectorAll(':scope > [data-account-item]')].map((n) => Number(n.dataset.accountItem))) })">
                            @php($visible = $group->accounts->filter(fn ($a) => ! $onlyActive || $a->active))
                            @forelse ($visible as $account)
                                <li data-account-item="{{ $account->id }}" wire:key="account-{{ $account->id }}" style="{{ $row }}">
                                    <span data-account-handle aria-hidden="true" title="{{ __('chart.edit.drag') }}" style="{{ $handle }}">⠿</span>
                                    <span style="flex:1 1 12rem;min-width:0;overflow-wrap:anywhere" class="{{ $account->active ? '' : 'text-gray-500' }}">
                                        @if ($numbers && filled($account->number))<span class="text-gray-500">{{ $account->number }}</span> @endif{{ $account->name }}
                                        @if ($account->money)<span class="text-gray-500"> · {{ __('accounting.money_kinds.'.$account->money) }}</span>@endif
                                    </span>
                                    <span class="text-gray-500" style="white-space:nowrap" data-bookings>{{ $bookings[$account->id] ?? 0 }} {{ __('chart.edit.bookings') }}</span>
                                    <label style="display:inline-flex;align-items:center;gap:.3rem;white-space:nowrap">
                                        <input type="checkbox" @checked($account->active) wire:click="toggleActive({{ $account->id }})" data-active="{{ $account->id }}"
                                            aria-label="{{ __('chart.edit.active') }}: {{ $account->name }}">
                                        <span aria-hidden="true">{{ __('chart.edit.active') }}</span>
                                    </label>
                                    <button type="button" style="{{ $arrow }}" wire:click="moveAccount({{ $account->id }}, -1)" aria-label="{{ __('chart.edit.up', ['name' => $account->name]) }}">↑</button>
                                    <button type="button" style="{{ $arrow }}" wire:click="moveAccount({{ $account->id }}, 1)" aria-label="{{ __('chart.edit.down', ['name' => $account->name]) }}">↓</button>
                                    {{ ($this->editAccountAction)(['account' => $account->id]) }}
                                    {{ ($this->deleteAccountAction)(['account' => $account->id]) }}
                                </li>
                            @empty
                                <li class="text-sm text-gray-500" style="padding:.35rem .25rem">{{ __('chart.edit.empty_group') }}</li>
                            @endforelse
                        </ul>
                        <div style="padding:.35rem .25rem">{{ ($this->createAccountAction)(['group' => $group->id]) }}</div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endforeach
    <x-filament-actions::modals />
</x-filament-panels::page>
