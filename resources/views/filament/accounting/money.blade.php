{{-- Package 19: the bank and cash accounts compared with the statement, on the page of the bank import (MoneyAccountsWidget). --}}
<x-filament-widgets::widget>
    <x-filament::section :heading="__('accounting.money_accounts')" :description="__('accounting.money_compare_hint')" collapsible data-money-accounts>
        <div class="grid gap-4 md:grid-cols-2">
            @forelse ($rows as $row)
                <div style="border:1px solid rgba(128,128,128,.3);border-radius:.6rem;padding:.75rem" data-money-account="{{ $row['account']->id }}">
                    <h3 class="font-semibold">{{ $row['account']->label() }}</h3>
                    <p class="text-sm text-gray-500">{{ __('accounting.money_kinds.'.$row['account']->money) }}{{ $row['account']->iban ? ' · '.$row['account']->iban : '' }}</p>
                    <p class="text-2xl font-semibold">{{ $row['balance'] }}</p>
                    <label class="mt-3 grid gap-1 text-sm">{{ __('accounting.statement_balance') }}
                        <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="statement.{{ $row['account']->id }}" placeholder="0,00" style="border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.4rem .6rem;background:transparent;max-width:12rem"></label>
                    @if ($row['difference'] !== null)
                        <p class="mt-1 text-sm" style="color:{{ $row['matches'] ? '#15803d' : '#b91c1c' }}">{{ $row['matches'] ? __('accounting.statement_matches') : __('accounting.statement_difference', ['amount' => $row['difference']]) }}</p>
                    @endif
                    @if ($row['funds'] !== [])
                        <p class="mt-3 text-sm font-semibold">{{ __('accounting.funds.on_account') }}</p>
                        <ul class="text-sm">@foreach ($row['funds'] as $fund)<li>{{ $fund['name'] }}: {{ ($money)($fund['balance']) }}</li>@endforeach</ul>
                        <p class="text-sm text-gray-500">{{ __('accounting.funds.difference', ['amount' => $row['funds_difference']]) }}</p>
                    @endif
                    <p class="mt-3 text-sm"><a class="underline" href="{{ $row['ledger'] }}">{{ __('accounting.ledger') }}</a></p>
                </div>
            @empty
                <p class="text-sm text-gray-500">{{ __('accounting.no_money_accounts') }}</p>
            @endforelse
        </div>
        @if ($unclear !== null)
            <div class="mt-4" style="border:1px solid rgba(128,128,128,.3);border-radius:.6rem;padding:.75rem" data-unclear-payments>
                <h3 class="font-semibold">{{ $unclear['name'] }}</h3>
                <p class="text-2xl font-semibold">{{ $unclear['balance'] }}</p>
                <p class="mt-1 text-sm">{{ trans_choice('accounting.unclear.count', $unclear['count'], ['count' => $unclear['count']]) }}</p>
                @if ($unclear['outgoing'] > 0)
                    <p class="mt-1 text-sm" data-unclear-outgoing>{{ trans_choice('accounting.unclear.outgoing', $unclear['outgoing'], ['count' => $unclear['outgoing']]) }}</p>
                @endif
                <p class="mt-1 text-sm text-gray-500">{{ __('accounting.unclear.hint') }}</p>
                @if ($unclear['outgoing'] > 0)
                    <p class="mt-3 text-sm"><a class="underline" href="{{ $unclear['outgoing_url'] }}">{{ __('accounting.unclear.outgoing_link') }}</a></p>
                @endif
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
