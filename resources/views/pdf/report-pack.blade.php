@php($money = fn (int $c) => \App\Support\Accounting\Money::format($c))
@php($title = __('statements.pack.title', ['period' => $pack['period']->name]))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 16mm 14mm 18mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #222; }
    h1 { font-size: 14pt; margin: 0 0 2mm; }
    h2 { font-size: 10.5pt; margin: 6mm 0 2mm; }
    .sub { color: #555; margin-bottom: 4mm; }
    .warn { background: #fdf0d5; color: #7a4b00; padding: 2mm 3mm; margin: 3mm 0; }
    .secret { color: #8a1c1c; font-weight: bold; }
    table { width: 100%; border-collapse: collapse; }
    thead { display: table-header-group; }
    th { text-align: left; border-bottom: 1px solid #555; padding: 2px 3px; }
    td { border-bottom: 1px solid #ddd; padding: 2px 3px; vertical-align: top; white-space: pre-line; }
    td.amount, th.amount { text-align: right; white-space: nowrap; }
    td.head { font-weight: bold; padding-top: 4px; }
    td.indent { padding-left: 4mm; }
    table.facts td { border: none; padding: 1px 3px; }
    table.facts td.label { color: #555; width: 32%; }
    .ok { color: #1d6b2f; }
    .wrong { color: #8a1c1c; font-weight: bold; }
    .report { page-break-before: always; }
    pre.journal { font-family: DejaVu Sans Mono, monospace; font-size: 6.4pt; line-height: 1.35; margin: 0; }
    .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #777; }
</style>
</head>
<body>
<div class="footer">{{ $title }} · {{ __('statements.pack.created') }} {{ $pack['created_at']->isoFormat('LLL') }} · <span class="secret">{{ __('lists.confidential') }}</span></div>

<h1>{{ __('statements.pack.heading') }}</h1>
<div class="sub">{{ $title }}</div>
<table class="facts">
    @if ($pack['organisation'] !== '')<tr><td class="label">{{ __('statements.pack.organisation') }}</td><td>{{ $pack['organisation'] }}</td></tr>@endif
    <tr><td class="label">{{ __('statements.pack.period') }}</td><td>{{ $pack['period']->name }} · {{ __('statements.pack.dates', ['from' => $pack['period']->starts_on->isoFormat('L'), 'to' => $pack['period']->ends_on->isoFormat('L')]) }}</td></tr>
    <tr><td class="label">{{ __('statements.pack.status') }}</td><td>{{ $pack['status'] }}</td></tr>
    @if ($pack['reopened'])<tr><td class="label"></td><td>{{ __('statements.pack.reopened', ['reason' => $pack['reopened']]) }}</td></tr>@endif
    <tr><td class="label">{{ __('statements.pack.created') }}</td><td>{{ $pack['created_at']->isoFormat('LLL') }}</td></tr>
    <tr><td class="label">{{ __('statements.pack.created_by') }}</td><td>{{ $pack['created_by'] }}</td></tr>
</table>
@unless ($pack['period']->isClosed())<p class="warn">{{ __('statements.pack.not_closed') }}</p>@endunless

<h2>{{ __('statements.pack.figures') }}</h2>
<table>
    @foreach ($pack['figures'] as $key => $value)
        <tr><td>{{ __('statements.pack.figure.'.$key) }}</td><td class="amount">{{ $key === 'bookings' ? $value : $money($value) }}</td></tr>
    @endforeach
</table>

<h2>{{ __('statements.pack.checks') }}</h2>
<table>
    @foreach ($pack['checks'] as $key => $difference)
        <tr><td>{{ __('statements.pack.check.'.$key) }}</td><td class="amount">@if ($difference === 0)<span class="ok">{{ __('statements.pack.check_ok') }}</span>@else<span class="wrong">{{ __('statements.pack.check_wrong', ['amount' => $money($difference)]) }}</span>@endif</td></tr>
    @endforeach
</table>

<h2>{{ __('statements.pack.contents') }}</h2>
<ol>@foreach ($pack['tables'] as $table)<li>{{ $table->title }}</li>@endforeach</ol>
<p class="secret">{{ __('statements.pack.confidential') }}</p>

@foreach ($pack['tables'] as $key => $table)
    <div class="report">
        <h1>{{ $table->title }}</h1>
        @if ($key === 'journal' && ($journalParts ?? []) !== [] && ($journal ?? null) === null)
        {{-- Too long for one PDF (0.45): printed in parts as the report "Journal". --}}
        <p>{{ __('statements.journal.in_parts', ['count' => count($journalParts)]) }}</p>
        <ul>@foreach ($journalParts as $label)<li>{{ $label }}</li>@endforeach</ul>
        @elseif ($key === 'journal' && isset($journal))
        {{-- As text: a table of a year of bookings is too big for the PDF library (see JournalPrint). --}}
        @foreach (array_chunk($journal, 60) as $block)<pre class="journal">{{ implode("\n", $block) }}</pre>@endforeach
        @else
        <table>
            {{-- Right-aligned: the columns with amounts; in reports with several text columns only those named here. --}}
            @php($amounts = ['journal' => [5, 6], 'open_items' => [2], 'payables' => [4, 5, 6, 7], 'fixed_assets' => [3, 4, 5, 6, 7, 8, 9]][$key] ?? null)
            <thead><tr>@foreach ($table->headers as $i => $header)<th @class(['amount' => $amounts === null ? $i > 0 : in_array($i, $amounts, true)])>{{ $header }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse ($table->rows as $row)
                @php($heading = count($row) <= 4 && array_filter(array_slice($row, 1), fn ($c) => $c !== '') === [])
                <tr>@foreach ($row as $i => $cell)<td @class(['amount' => $amounts === null ? $i > 0 : in_array($i, $amounts, true), 'head' => $heading && $i === 0, 'indent' => $i === 0 && str_starts_with((string) $cell, '  ')])>{{ trim((string) $cell) }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ max(1, count($table->headers)) }}">{{ __('lists.empty') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        @endif
    </div>
@endforeach
</body>
</html>
