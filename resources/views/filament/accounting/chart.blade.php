<x-filament-panels::page>
    @php($field = 'border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.4rem .6rem;background:transparent')
    @php($money = fn (int $c) => \App\Support\Accounting\Money::format($c))
    @php($grid = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,22rem),1fr));gap:1.5rem')
    <div class="flex flex-wrap items-end gap-3 text-sm" data-chart-filters>
        @if ($periods !== [])
            <x-combobox wire:model.live="period" :options="$periods" :current="$this->period" :label="__('chart.overview.period')" :input-style="$field" />
        @endif
        @if ($numbers)
            <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="byNumber"> {{ __('chart.overview.by_number') }}</label>
        @endif
    </div>
    @if ($overview === null)
        <x-filament::section><p class="text-sm">{{ __('chart.overview.no_period') }}</p></x-filament::section>
    @else
        @php($result = $overview['result'])
        <x-filament::section :heading="__('chart.overview.result_view')" :description="__('chart.overview.movement', ['period' => $selected->name])" data-chart-result>
            <div style="{{ $grid }}">
                @include('filament.accounting.chart-side', ['side' => $result['left'], 'period' => $selected, 'caption' => __('accounting.types.expense'),
                    'totalLabel' => __('chart.overview.total', ['what' => __('accounting.types.expense')])])
                @include('filament.accounting.chart-side', ['side' => $result['right'], 'period' => $selected, 'caption' => __('accounting.types.income'),
                    'totalLabel' => __('chart.overview.total', ['what' => __('accounting.types.income')])])
            </div>
            <p class="mt-4 text-base font-semibold" data-chart-outcome>
                {{ $result['result'] >= 0 ? __('chart.overview.surplus') : __('chart.overview.deficit') }}: {{ $money(abs($result['result'])) }}
            </p>
        </x-filament::section>
        @php($balance = $overview['balance'])
        <x-filament::section :heading="__('chart.overview.balance_view')" :description="__('chart.overview.balance_on', ['date' => $balance['day']->isoFormat('L')])" data-chart-balance>
            <div style="{{ $grid }}">
                @include('filament.accounting.chart-side', ['side' => $balance['left'], 'period' => $selected, 'caption' => __('accounting.types.asset'),
                    'totalLabel' => __('chart.overview.total_assets')])
                @include('filament.accounting.chart-side', ['side' => $balance['right'], 'period' => $selected, 'caption' => __('accounting.types.liability').' · '.__('accounting.types.equity'),
                    'extra' => $balance['open_result'] !== 0 ? [__('chart.overview.result_open') => $balance['open_result']] : [], 'totalLabel' => __('chart.overview.total_liabilities')])
            </div>
            @if ($balance['difference'] !== 0)
                <p class="mt-4 text-sm" style="color:var(--kasmin-bad)" data-chart-difference>{{ __('chart.overview.difference') }}: {{ $money($balance['difference']) }}</p>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
