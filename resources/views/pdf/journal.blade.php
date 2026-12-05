<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 14mm 13mm 16mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #222; }
    h1 { font-size: 14pt; margin: 0 0 3mm; }
    pre.journal { font-family: DejaVu Sans Mono, monospace; font-size: 6.4pt; line-height: 1.35; margin: 0; }
    .footer { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7pt; color: #777; }
    .secret { color: #8a1c1c; font-weight: bold; }
</style>
</head>
<body>
<div class="footer">{{ $title }} · {{ \App\Support\LocalTime::now()->isoFormat('LLL') }} · <span class="secret">{{ __('lists.confidential') }}</span></div>
<h1>{{ $title }}</h1>
{{-- In blocks of 60 lines: DomPDF takes quadratic time for one long text that breaks over many pages (2,500 lines 12 s,
     10,000 lines almost 3 minutes); in blocks the time grows with the lines (0.45). --}}
@foreach (array_chunk($lines, 60) as $block)
<pre class="journal">{{ implode("\n", $block) }}</pre>
@endforeach
</body>
</html>
