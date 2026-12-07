{{--
    One side of the overview of the chart (package 19): per type its groups, per group its accounts with their balance and the
    total of the group, at the end the total of the side. $side: ['sections' => …, 'total' => int]; $caption: what the table
    holds; $extra: rows below the groups (label => cents), e.g. the result not closed yet; $totalLabel; $period.
--}}
@php($extra ??= [])
@php($money = fn (int $c) => \App\Support\Accounting\Money::format($c))
@php($cell = 'padding:.3rem .25rem;vertical-align:top')
<table class="w-full text-sm" data-chart-side>
    <caption class="sr-only">{{ $caption }}</caption>
    <thead class="sr-only"><tr><th scope="col">{{ __('accounting.account') }}</th><th scope="col">{{ __('accounting.amount') }}</th></tr></thead>
    <tbody>
    @foreach ($side['sections'] as $section)
        <tr><th colspan="2" scope="rowgroup" style="{{ $cell }};text-align:start;font-size:1rem;padding-top:.6rem">{{ __('accounting.types.'.$section['type']) }}</th></tr>
        @foreach ($section['groups'] as $group)
            <tr data-chart-group="{{ $group['group']->id }}"><th colspan="2" scope="rowgroup" style="{{ $cell }};text-align:start;font-weight:600;padding-inline-start:.75rem">{{ $group['group']->name }}</th></tr>
            @foreach ($group['rows'] as $row)
                <tr class="border-t border-gray-200 dark:border-white/10" data-chart-account="{{ $row['account']->id }}">
                    <td style="{{ $cell }};padding-inline-start:1.5rem">
                        <a class="underline" href="{{ $this->ledgerUrl($row['account'], $period) }}" aria-label="{{ __('chart.overview.ledger', ['account' => $row['account']->label()]) }}">{{ $row['account']->label() }}</a>
                        @if ($row['inactive'])<span class="text-gray-500"> ({{ __('chart.overview.inactive') }})</span>@endif
                    </td>
                    <td style="{{ $cell }};text-align:end;white-space:nowrap">{{ $money($row['cents']) }}</td>
                </tr>
                @foreach ($row['funds'] as $fund)
                    <tr data-chart-fund="{{ $fund['fund']->id }}">
                        <td class="text-gray-500" style="{{ $cell }};padding-inline-start:2.5rem">{{ __('chart.overview.fund_line', ['fund' => $fund['fund']->name]) }}</td>
                        <td class="text-gray-500" style="{{ $cell }};text-align:end;white-space:nowrap">{{ $money($fund['cents']) }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="border-t border-gray-200 dark:border-white/10" data-chart-group-total="{{ $group['group']->id }}">
                <td style="{{ $cell }};padding-inline-start:.75rem;font-style:italic">{{ __('chart.overview.total_group', ['group' => $group['group']->name]) }}</td>
                <td style="{{ $cell }};text-align:end;white-space:nowrap;font-style:italic">{{ $money($group['total']) }}</td>
            </tr>
        @endforeach
    @endforeach
    @foreach ($extra as $label => $cents)
        <tr class="border-t border-gray-200 dark:border-white/10" data-chart-extra>
            <td style="{{ $cell }};padding-inline-start:.75rem">{{ $label }}</td>
            <td style="{{ $cell }};text-align:end;white-space:nowrap">{{ $money($cents) }}</td>
        </tr>
    @endforeach
    <tr style="border-top:2px solid rgba(128,128,128,.6)" data-chart-total>
        <th scope="row" style="{{ $cell }};text-align:start">{{ $totalLabel }}</th>
        <td style="{{ $cell }};text-align:end;white-space:nowrap;font-weight:600">{{ $money($side['total'] + array_sum($extra)) }}</td>
    </tr>
    </tbody>
</table>
