<x-filament-panels::page>
    <div class="flex flex-wrap items-end gap-3 text-sm" data-reports>
        <label class="grid gap-1">{{ __('accounting.reports.report') }}
            <select wire:model.live="report" class="kasmin-input">@foreach ($this->reports() as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        @if (in_array($report, ['income', 'cash', 'cost_centers', 'budget', 'funds', 'fixed_assets', 'journal'], true))
            <x-combobox wire:model.live="period" :options="$periods" :current="$this->period" :label="__('accounting.period')" />
        @endif
        @if (in_array($report, ['income', 'cash', 'budget'], true) && $centers !== [])
            <x-combobox wire:model.live="costCenter" :options="['' => __('accounting.reports.all')] + $centers" :current="$this->costCenter" :label="__('accounting.cost_center')" />
        @endif
        @if (in_array($report, ['balance', 'assets', 'open_items', 'payables'], true))
            <div class="grid gap-1"><label for="report-day">{{ __('accounting.reports.on_day') }}</label><x-admin-date wire:ignore id="report-day" :name="__('accounting.reports.on_day')" state="$wire.entangle('day', true)" :message="\App\Support\Input\DateText::message()" /></div>
        @endif
        @if ($report === 'assets')
            <div class="grid gap-1"><label for="report-compare">{{ __('statements.assets.compare') }}</label><x-admin-date wire:ignore id="report-compare" :name="__('statements.assets.compare')" state="$wire.entangle('compare', true)" :message="\App\Support\Input\DateText::message()" /></div>
        @endif
        @if ($report === 'ledger')
            <x-combobox wire:model.live="account" :options="['' => '–'] + $accounts" :current="$this->account" :label="__('accounting.account')" />
            <div class="grid gap-1"><label for="report-from">{{ __('accounting.periods.from') }}</label><x-admin-date wire:ignore id="report-from" :name="__('accounting.periods.from')" state="$wire.entangle('from', true)" :message="\App\Support\Input\DateText::message()" /></div>
            <div class="grid gap-1"><label for="report-to">{{ __('accounting.periods.to') }}</label><x-admin-date wire:ignore id="report-to" :name="__('accounting.periods.to')" state="$wire.entangle('to', true)" :message="\App\Support\Input\DateText::message()" /></div>
        @endif
        @if ($table && count($journalParts) > 1)
            {{-- A long journal is printed in parts by date (0.45). --}}
            <label class="grid gap-1">{{ __('letters.part') }}
                <select wire:model="part" class="kasmin-input" data-journal-part>@foreach ($journalParts as $n => $label)<option value="{{ $n }}">{{ $label }}</option>@endforeach</select></label>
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
            {{-- The journal in pages: a year at once was a megabyte of HTML. Above and below the table, so that nobody scrolls back on a phone. --}}
            @includeWhen($report === 'journal' && $journalPages > 1, 'filament.accounting.journal-pages')
            <div class="overflow-x-auto"><table class="w-full text-sm" data-report-table>
                <thead><tr>@foreach ($table->headers as $i => $header)<th class="py-1" style="text-align:{{ $i === 0 ? 'start' : 'end' }}">{{ $header }}</th>@endforeach</tr></thead>
                <tbody>
                {{-- At most SCREEN_ROWS rows on the page (0.45): a ledger of 10,000 lines as HTML needs more than the 128 MB of a
                     web hoster; the exports have every row. The journal comes in pages of whole bookings instead and is never
                     cut: the rows behind the cut would be on no page, and the page would lose its row "carried forward". --}}
                @php($cut = $report !== 'journal' && count($table->rows) > \App\Filament\Pages\AccountingReportsPage::SCREEN_ROWS)
                @forelse ($cut ? array_slice($table->rows, 0, \App\Filament\Pages\AccountingReportsPage::SCREEN_ROWS) : $table->rows as $row)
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
            @includeWhen($report === 'journal' && $journalPages > 1, 'filament.accounting.journal-pages')
            @if ($cut)
                <p class="mt-3 text-sm text-gray-500" data-report-cut>{{ __('accounting.reports.cut', ['shown' => \App\Filament\Pages\AccountingReportsPage::SCREEN_ROWS, 'rows' => count($table->rows)]) }}</p>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
