<x-filament-panels::page>
    @php($field = 'border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.4rem .6rem;background:transparent')
    <div class="flex flex-wrap items-end gap-3 text-sm" data-reports>
        <label class="grid gap-1">{{ __('accounting.reports.report') }}
            <select wire:model.live="report" style="{{ $field }}">@foreach ($this->reports() as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        @if (in_array($report, ['income', 'cash', 'cost_centers', 'budget', 'funds', 'fixed_assets', 'journal'], true))
            <label class="grid gap-1">{{ __('accounting.period') }}
                <select wire:model.live="period" style="{{ $field }}">@foreach ($periods as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        @endif
        @if (in_array($report, ['income', 'cash', 'budget'], true) && $centers !== [])
            <label class="grid gap-1">{{ __('accounting.cost_center') }}
                <select wire:model.live="costCenter" style="{{ $field }}"><option value="">{{ __('accounting.reports.all') }}</option>@foreach ($centers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        @endif
        @if (in_array($report, ['balance', 'assets', 'open_items', 'advances', 'payables'], true))
            <label class="grid gap-1">{{ __('accounting.reports.on_day') }}<input type="date" wire:model.live="day" style="{{ $field }}"></label>
        @endif
        @if ($report === 'assets')
            <label class="grid gap-1">{{ __('statements.assets.compare') }}<input type="date" wire:model.live="compare" style="{{ $field }}"></label>
        @endif
        @if ($report === 'ledger')
            <label class="grid gap-1">{{ __('accounting.account') }}
                <select wire:model.live="account" style="{{ $field }}"><option value="">–</option>@foreach ($accounts as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
            <label class="grid gap-1">{{ __('accounting.periods.from') }}<input type="date" wire:model.live="from" style="{{ $field }}"></label>
            <label class="grid gap-1">{{ __('accounting.periods.to') }}<input type="date" wire:model.live="to" style="{{ $field }}"></label>
        @endif
        @if ($table && count($journalParts) > 1)
            {{-- A long journal is printed in parts by date (0.45). --}}
            <label class="grid gap-1">{{ __('letters.part') }}
                <select wire:model="part" style="{{ $field }}" data-journal-part>@foreach ($journalParts as $n => $label)<option value="{{ $n }}">{{ $label }}</option>@endforeach</select></label>
        @endif
        @if ($table)
            <div class="flex gap-2">
                @foreach (['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'] as $format => $label)
                    <x-filament::button color="gray" size="sm" wire:click="export('{{ $format }}')" icon="heroicon-o-arrow-down-tray">{{ $label }}</x-filament::button>
                @endforeach
            </div>
        @endif
    </div>
    @if ($table === null)
        <p class="text-sm text-gray-500">{{ __('accounting.reports.choose') }}</p>
    @else
        <x-filament::section :heading="$table->title">
            <div class="overflow-x-auto"><table class="w-full text-sm" data-report-table>
                <thead><tr>@foreach ($table->headers as $i => $header)<th class="py-1" style="text-align:{{ $i === 0 ? 'start' : 'end' }}">{{ $header }}</th>@endforeach</tr></thead>
                <tbody>
                {{-- At most SCREEN_ROWS rows on the page (0.45): a journal of 10,000 bookings as HTML needs more than the 128 MB of a
                     web hoster; the exports have every row. --}}
                @forelse (array_slice($table->rows, 0, \App\Filament\Pages\AccountingReportsPage::SCREEN_ROWS) as $row)
                    {{-- Two spaces in front of the first cell are one step in; a row with nothing but its first cell is a heading. --}}
                    @php($first = (string) ($row[0] ?? ''))
                    @php($level = intdiv(strlen($first) - strlen(ltrim($first, ' ')), 2))
                    @php($heading = count($row) > 1 && array_filter(array_slice($row, 1), fn ($cell) => (string) $cell !== '') === [])
                    {{-- Columns right-aligned like their headings (inline: the class text-end is not in the compiled styles); an amount is never broken. --}}
                    <tr class="border-t border-gray-200 dark:border-white/10">@foreach ($row as $i => $cell)<td class="py-1 {{ $heading ? 'font-semibold' : '' }}" style="text-align:{{ $i === 0 ? 'start' : 'end' }};white-space:{{ $i > 0 && preg_match('/^[-−+]?\d[\d.,]*(\s\S{1,4})?$/u', trim((string) $cell)) === 1 ? 'nowrap;padding-inline-start:.75rem' : 'pre-wrap' }}{{ $i === 0 && $level > 0 ? ';padding-inline-start:'.$level.'rem' : '' }}">{{ trim((string) $cell) }}</td>@endforeach</tr>
                @empty
                    <tr><td class="py-2 text-gray-500" colspan="{{ count($table->headers) }}">{{ __('accounting.reports.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @if (count($table->rows) > \App\Filament\Pages\AccountingReportsPage::SCREEN_ROWS)
                <p class="mt-3 text-sm text-gray-500" data-report-cut>{{ __('accounting.reports.cut', ['shown' => \App\Filament\Pages\AccountingReportsPage::SCREEN_ROWS, 'rows' => count($table->rows)]) }}</p>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
