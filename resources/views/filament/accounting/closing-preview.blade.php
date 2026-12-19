@php($money = fn (int $c) => \App\Support\Accounting\Money::format($c))
<div class="space-y-4 text-sm" data-closing-preview>
    @foreach ($preview['errors'] as $error)
        <p class="rounded-lg p-3" style="background:#fde2e2;color:#7f1d1d">{{ $error }}</p>
    @endforeach
    @foreach ($preview['warnings'] as $warning)
        <p class="rounded-lg p-3" style="background:#fdf0d5;color:#7a4b00">{{ $warning }}</p>
    @endforeach
    @if (($preview['depreciation'] ?? []) !== [])
        <div class="overflow-x-auto" data-depreciation>
            <table class="w-full">
                <thead><tr>
                    <th class="py-1" style="text-align:start">{{ __('accounting.assets.depreciation_heading') }}</th>
                    @if (\App\Support\Accounting\Accounting::costCenters())<th class="py-1" style="text-align:start">{{ __('accounting.cost_center') }}</th>@endif
                    <th class="py-1" style="text-align:end">{{ __('accounting.amount') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($preview['depreciation'] as $row)
                    <tr class="border-t border-gray-200 dark:border-white/10">
                        <td class="py-1">{{ $row['asset']->name }}</td>
                        @if (\App\Support\Accounting\Accounting::costCenters())<td class="py-1">{{ \App\Models\CostCenter::query()->find($row['cost_center_id'])?->name }}</td>@endif
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $money($row['cents']) }}</td>
                    </tr>
                @endforeach
                <tr class="border-t border-gray-200 dark:border-white/10 font-semibold">
                    <td class="py-1" @if (\App\Support\Accounting\Accounting::costCenters()) colspan="2" @endif>{{ __('accounting.reports.total', ['what' => __('accounting.assets.depreciation_heading')]) }}</td>
                    <td class="py-1" style="text-align:end;white-space:nowrap">{{ $money((int) collect($preview['depreciation'])->sum('cents')) }}</td>
                </tr>
                </tbody>
            </table>
            <p class="text-gray-500">{{ __('accounting.assets.depreciation_explain') }}</p>
        </div>
    @endif
    @php($deferrals = ($preview['deferrals'] ?? []) + ['moved' => [], 'carried' => [], 'fees' => []])
    @if ($deferrals['moved'] !== [])
        <div class="overflow-x-auto" data-deferrals-moved>
            <table class="w-full">
                <thead><tr>
                    <th class="py-1" style="text-align:start">{{ __('accounting.deferrals.closing_moved') }}</th>
                    <th class="py-1" style="text-align:start">{{ __('accounting.account') }}</th>
                    <th class="py-1" style="text-align:start">{{ __('accounting.date') }}</th>
                    <th class="py-1" style="text-align:end">{{ __('accounting.closing.result') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($deferrals['moved'] as $row)
                    <tr class="border-t border-gray-200 dark:border-white/10">
                        <td class="py-1">{{ $row['event']->title }}</td>
                        <td class="py-1">{{ \App\Models\Account::query()->find($row['account_id'])?->label() }}@if (\App\Support\Accounting\Accounting::costCenters() && $row['cost_center_id']) <span class="text-gray-500">· {{ \App\Models\CostCenter::query()->find($row['cost_center_id'])?->name }}</span>@endif</td>
                        <td class="py-1">{{ $row['date']->isoFormat('L') }} <span class="text-gray-500">({{ $row['booked'] ? __('accounting.deferrals.booked') : __('accounting.deferrals.when_closing') }})</span></td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $money($row['cents']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if ($deferrals['carried'] !== [] || $deferrals['fees'] !== [])
        <div class="overflow-x-auto" data-deferrals-carried>
            <table class="w-full">
                <thead><tr>
                    <th class="py-1" style="text-align:start">{{ __('accounting.deferrals.closing_carried') }}</th>
                    <th class="py-1" style="text-align:start">{{ __('accounting.deferrals.moves_on') }}</th>
                    <th class="py-1" style="text-align:end">{{ __('accounting.deferrals.prepaid') }}</th>
                    <th class="py-1" style="text-align:end">{{ __('accounting.deferrals.deferred_income') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($deferrals['carried'] as $row)
                    <tr class="border-t border-gray-200 dark:border-white/10">
                        <td class="py-1">{{ $row['event']->title }} <span class="text-gray-500">({{ $row['event']->starts_at->isoFormat('L') }})</span></td>
                        <td class="py-1">{{ $row['held'] ? __('accounting.deferrals.held') : ($row['due']?->isoFormat('L') ?? __('accounting.deferrals.waits')) }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $row['prepaid'] !== 0 ? $money($row['prepaid']) : '' }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $row['deferred_income'] !== 0 ? $money($row['deferred_income']) : '' }}</td>
                    </tr>
                @endforeach
                {{-- 154B (package 19): membership fees for a later period. --}}
                @foreach ($deferrals['fees'] as $fee)
                    <tr class="border-t border-gray-200 dark:border-white/10" data-deferred-fees="{{ $fee['day']->toDateString() }}">
                        <td class="py-1">{{ __('accounting.deferrals.fees_row', ['date' => $fee['day']->isoFormat('L')]) }}</td>
                        <td class="py-1">{{ $fee['due']?->isoFormat('L') ?? __('accounting.deferrals.waits') }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $fee['prepaid'] !== 0 ? $money($fee['prepaid']) : '' }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $fee['deferred_income'] !== 0 ? $money($fee['deferred_income']) : '' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if ($deferrals['moved'] !== [] || $deferrals['carried'] !== [] || $deferrals['fees'] !== [])<p class="text-gray-500">{{ __('accounting.deferrals.closing_explain') }}</p>@endif
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead><tr class="text-start">
                <th class="py-1" style="text-align:start">{{ __('accounting.cost_center') }}</th>
                <th class="py-1" style="text-align:end">{{ __('accounting.closing.before') }}</th>
                <th class="py-1" style="text-align:end">{{ __('accounting.closing.allocation') }}</th>
                <th class="py-1" style="text-align:end">{{ __('accounting.closing.after') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($preview['rows'] as $row)
                <tr class="border-t border-gray-200 dark:border-white/10">
                    <td class="py-1">{{ $row['cost_center']->name }}@unless ($row['cost_center']->carries) <span class="text-gray-500">({{ __('accounting.cost_centers.allocated') }})</span>@endunless</td>
                    <td class="py-1" style="text-align:end;white-space:nowrap">{{ $money($row['before']) }}</td>
                    <td class="py-1" style="text-align:end;white-space:nowrap">{{ $row['allocation'] === 0 ? '' : $money($row['allocation']) }}</td>
                    <td class="py-1 font-semibold" style="text-align:end;white-space:nowrap">{{ $money($row['after']) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-2 text-gray-500">{{ __('accounting.closing.nothing') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($preview['funds'] !== [])
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead><tr>
                    <th class="py-1" style="text-align:start">{{ __('accounting.fund') }}</th>
                    <th class="py-1" style="text-align:end">{{ __('accounting.closing.fund_before') }}</th>
                    <th class="py-1" style="text-align:end">{{ __('accounting.closing.result') }}</th>
                    <th class="py-1" style="text-align:end">{{ __('accounting.closing.fund_after') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($preview['funds'] as $row)
                    <tr class="border-t border-gray-200 dark:border-white/10" @if ($row['after'] < 0) style="color:var(--kasmin-bad)" @endif>
                        <td class="py-1">{{ $row['fund']->name }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $money($row['before']) }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $money($row['result']) }}</td>
                        <td class="py-1 font-semibold" style="text-align:end;white-space:nowrap">{{ $money($row['after']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <p class="text-gray-500">{{ __('accounting.closing.explain') }}</p>
</div>
