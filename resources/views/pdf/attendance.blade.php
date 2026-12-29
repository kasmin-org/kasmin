<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ $list->title }}</title>
<style>
    @page { margin: 14mm 12mm 16mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #222; }
    h1 { font-size: 14pt; margin: 0 0 1mm; }
    h2 { font-size: 12pt; margin: 0 0 2mm; }
    .sub { color: #555; margin-bottom: 4mm; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    thead { display: table-header-group; }
    th { text-align: left; border-bottom: 1px solid #555; padding: 3px; }
    td { border-bottom: 1px solid #bbb; padding: 3px; vertical-align: middle; height: 8mm; }
    td.no { width: 8mm; color: #555; }
    th.sign, td.sign { width: 45mm; border-left: 1px solid #bbb; }
    tr { page-break-inside: avoid; }
    .part { page-break-after: always; }
    .part:last-child { page-break-after: auto; }
    .count { color: #555; margin-top: 2mm; }
    .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #777; }
</style>
</head>
<body>
<div class="footer">{{ $list->title }} · {{ \App\Support\LocalTime::now()->isoFormat('LLL') }}</div>
@foreach ($list->sections as $section)
    <div class="part">
        <h1>{{ $list->title }}</h1>
        <div class="sub">{{ $list->about }}</div>
        @if ($section['title'] !== '')<h2>{{ $section['title'] }}</h2>@endif
        {{-- One table per 25 rows (about a page), each with its header: DomPDF takes quadratic time for one long table
             that breaks over many pages – 300 rows with 22 columns took over 30 s, in blocks half of it (0.39.1). --}}
        @foreach (($section['rows'] === [] ? [[]] : array_chunk($section['rows'], 25)) as $block)
        <table>
            <thead><tr>@foreach ($list->sectionHeaders as $c => $h)<th @class(['sign' => $c === count($list->sectionHeaders) - 1])>{{ $h }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse ($block as $row)
                <tr>@foreach ($row as $c => $cell)<td @class(['no' => $c === 0, 'sign' => $c === count($row) - 1])>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ max(1, count($list->sectionHeaders)) }}">{{ $list->emptyText() }}</td></tr>
            @endforelse
            </tbody>
        </table>
        @endforeach
        <p class="count">{{ trans_choice('calendar.attendance.count', collect($section['rows'])->filter(fn ($r) => ($r[1] ?? '') !== '')->count(), ['count' => collect($section['rows'])->filter(fn ($r) => ($r[1] ?? '') !== '')->count()]) }}</p>
    </div>
@endforeach
</body>
</html>
