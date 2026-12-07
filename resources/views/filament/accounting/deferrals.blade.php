@php($money = fn (int $c) => \App\Support\Accounting\Money::format($c))
<x-filament-panels::page>
    <x-filament::section>
        <p class="text-sm">{{ __('accounting.deferrals.intro') }}</p>
    </x-filament::section>
    <x-filament::section>
        <div class="overflow-x-auto text-sm" data-deferrals>
            <table class="w-full">
                <thead><tr>
                    <th class="py-1" style="text-align:start">{{ __('accounting.deferrals.event') }}</th>
                    <th class="py-1" style="text-align:start">{{ __('accounting.deferrals.moves_on') }}</th>
                    <th class="py-1" style="text-align:end">{{ __('accounting.deferrals.prepaid') }}</th>
                    <th class="py-1" style="text-align:end">{{ __('accounting.deferrals.deferred_income') }}</th>
                    @if ($edit)<th class="py-1"></th>@endif
                </tr></thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-gray-200 dark:border-white/10" data-event="{{ $row['event']->id }}">
                        <td class="py-1">{{ $row['event']->title }}<br><span class="text-gray-500">{{ __('accounting.deferrals.starts') }} {{ $row['event']->starts_at->isoFormat('L') }}</span></td>
                        <td class="py-1">{{ $row['held'] ? __('accounting.deferrals.held') : ($row['due'] === null ? __('accounting.deferrals.waits') : ($row['due']->isFuture() ? $row['due']->isoFormat('L') : __('accounting.deferrals.due'))) }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $row['prepaid'] !== 0 ? $money($row['prepaid']) : '' }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $row['deferred_income'] !== 0 ? $money($row['deferred_income']) : '' }}</td>
                        @if ($edit)
                            <td class="py-1" style="text-align:end">
                                <div style="display:flex;flex-wrap:wrap;gap:.5rem;justify-content:flex-end">
                                    {{ ($this->holdAction)(['event' => $row['event']->id, 'held' => ! $row['held']]) }}
                                    {{ ($this->writeOffAction)(['event' => $row['event']->id]) }}
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    @if ($fees === [])
                        <tr><td colspan="5" class="py-2 text-gray-500">{{ __('accounting.deferrals.none') }}</td></tr>
                    @endif
                @endforelse
                {{-- 154B (package 19): the membership fees for a later period, one row per first day of their period. --}}
                @foreach ($fees as $fee)
                    <tr class="border-t border-gray-200 dark:border-white/10" data-deferred-fees="{{ $fee['day']->toDateString() }}">
                        <td class="py-1">{{ __('accounting.deferrals.fees_row', ['date' => $fee['day']->isoFormat('L')]) }}<br><span class="text-gray-500">{{ __('accounting.deferrals.fees_hint') }}</span></td>
                        <td class="py-1">{{ $fee['due'] === null ? __('accounting.deferrals.waits') : ($fee['due']->isFuture() ? $fee['due']->isoFormat('L') : __('accounting.deferrals.due')) }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $fee['prepaid'] !== 0 ? $money($fee['prepaid']) : '' }}</td>
                        <td class="py-1" style="text-align:end;white-space:nowrap">{{ $fee['deferred_income'] !== 0 ? $money($fee['deferred_income']) : '' }}</td>
                        @if ($edit)<td class="py-1"></td>@endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-panels::page>
