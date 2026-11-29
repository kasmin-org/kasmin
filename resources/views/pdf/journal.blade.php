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
<div class="footer">{{ $title }} · {{ now()->isoFormat('LLL') }} · <span class="secret">{{ __('lists.confidential') }}</span></div>
<h1>{{ $title }}</h1>
<pre class="journal">{{ implode("\n", $lines) }}</pre>
</body>
</html>
