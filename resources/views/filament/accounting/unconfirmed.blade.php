@php($money = fn (int $c) => \App\Support\Accounting\Money::format($c))
<div class="space-y-3 text-sm" data-unconfirmed>
    <p class="text-gray-500">{{ __('accounting.bank.unconfirmed_hint') }}</p>
    @if ($rows->isEmpty())
        <p>{{ __('accounting.bank.unconfirmed_none') }}</p>
    @else
        <div class="overflow-x-auto"><table class="w-full">
            <thead><tr>
                <th class="py-1" style="text-align:start">{{ __('accounting.date') }}</th>
                <th class="py-1" style="text-align:start">{{ __('accounting.number_short') }}</th>
                <th class="py-1" style="text-align:start">{{ __('accounting.text') }}</th>
                <th class="py-1" style="text-align:start">{{ __('accounting.bank.account') }}</th>
                <th class="py-1" style="text-align:end">{{ __('accounting.bank.amount') }}</th>
            </tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr class="border-t border-gray-200 dark:border-white/10">
                    <td class="py-1 whitespace-nowrap">{{ $row['entry']->date->isoFormat('L') }}<br><span class="text-gray-500">{{ __('accounting.bank.days', ['days' => $row['days']]) }}</span></td>
                    <td class="py-1">{{ $row['entry']->number }}</td>
                    <td class="py-1">{{ $row['entry']->text }}<br><span class="text-gray-500">{{ __('accounting.kinds.'.$row['entry']->kind) }}</span></td>
                    <td class="py-1">{{ $row['account']->name }}</td>
                    <td class="py-1 whitespace-nowrap" style="text-align:end;white-space:nowrap">{{ $money($row['cents']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>
