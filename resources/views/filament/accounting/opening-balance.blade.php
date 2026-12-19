{{--
    Package 19 (118): the opening balance sheet. Two columns – assets | liabilities, funds and equity – with a field per account and
    fund; the totals and the difference are worked out on the server while typing (debounced). The open items Kasmin finds itself
    are read only.
--}}
@php
    $cell = 'padding:.3rem .25rem;vertical-align:middle';
    $field = 'border:1px solid rgba(128,128,128,.45);border-radius:.4rem;padding:.25rem .5rem;background:transparent;width:9rem;max-width:100%;text-align:end';
    $grid = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,22rem),1fr));gap:1.5rem';
@endphp
<x-filament-panels::page>
    <x-filament::section>
        <div class="text-sm" style="display:grid;gap:.5rem" data-opening-intro>
            @if ($start !== null)
                <p>{{ __('chart.opening.intro', ['date' => $start->isoFormat('L')]) }}</p>
            @else
                <p>{{ __('chart.opening.no_period') }}</p>
            @endif
            @if ($closed && $start !== null)
                <p style="color:var(--kasmin-warn)" data-opening-closed>{{ __('chart.opening.closed') }}</p>
            @endif
            <p class="text-gray-500">{{ __('chart.opening.automatic_hint') }}</p>
        </div>
    </x-filament::section>
    @if ($start !== null)
        <div style="{{ $grid }}">
            @foreach (['asset' => $assets, 'passive' => $passive] as $side => $rows)
                <x-filament::section :heading="$side === 'asset' ? __('chart.opening.assets') : __('chart.opening.liabilities')">
                    <table class="w-full text-sm" data-opening-side="{{ $side }}">
                        <caption class="sr-only">{{ $side === 'asset' ? __('chart.opening.assets') : __('chart.opening.liabilities') }}</caption>
                        <thead class="sr-only"><tr><th scope="col">{{ __('accounting.account') }}</th><th scope="col">{{ __('accounting.amount') }}</th></tr></thead>
                        <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-t border-gray-200 dark:border-white/10" data-opening-row="{{ $row['key'] }}">
                                @php($input = ! $row['automatic'] && $editable)
                                <td style="{{ $cell }}">
                                    @if ($input)<label for="opening-{{ $row['key'] }}">{{ $row['label'] }}</label> @else {{ $row['label'] }} @endif
                                    @if ($row['automatic'])<span class="text-gray-500"> · {{ __('chart.opening.automatic') }}</span>@endif
                                </td>
                                <td style="{{ $cell }};text-align:end;white-space:nowrap">
                                    @if (! $input)
                                        {{ $money($row['automatic'] ? $row['cents'] : ($this->cents()[$row['key']] ?? $row['cents'])) }}
                                    @else
                                        <input id="opening-{{ $row['key'] }}" type="text" inputmode="decimal" wire:model.live.debounce.500ms="values.{{ $row['key'] }}" style="{{ $field }}" autocomplete="off">
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        <tr style="border-top:2px solid rgba(128,128,128,.6)">
                            <th scope="row" style="{{ $cell }};text-align:start">{{ $side === 'asset' ? __('chart.overview.total_assets') : __('chart.overview.total_liabilities') }}</th>
                            <td style="{{ $cell }};text-align:end;white-space:nowrap;font-weight:600" data-opening-total="{{ $side }}">{{ $money($side === 'asset' ? $check['assets'] : $check['liabilities']) }}</td>
                        </tr>
                        </tbody>
                    </table>
                </x-filament::section>
            @endforeach
        </div>
        <x-filament::section>
            <div role="status" aria-live="polite" class="text-sm" data-opening-check>
                @if ($check['difference'] === 0)
                    <p style="color:var(--kasmin-good);font-weight:600">{{ __('chart.opening.balanced') }}</p>
                @else
                    <p style="color:var(--kasmin-warn);font-weight:600">{{ __('chart.opening.difference', ['difference' => $money($check['difference']), 'fund' => $money($check['general_fund'])]) }}</p>
                @endif
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
