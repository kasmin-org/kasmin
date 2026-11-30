{{-- Address labels (V10): A4 sheets of labels without margins, every label placed absolutely; empty cells are skipped labels. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #111; }
    .sheet { position: relative; width: 210mm; height: 296mm; overflow: hidden; }
    .next { page-break-before: always; }
    .label { position: absolute; overflow: hidden; box-sizing: border-box; padding: 5mm 6mm; line-height: 1.3; white-space: pre-line; }
    .label strong { font-weight: bold; }
</style>
</head>
<body>
@foreach ($pages as $p => $cells)
    <div class="sheet{{ $p > 0 ? ' next' : '' }}">
        @foreach ($cells as $n => $address)
            @if ($address !== null)
                @php
                    $column = $n % $sheet['columns'];
                    $row = intdiv($n, $sheet['columns']);
                @endphp
                <div class="label" style="left: {{ $left + $column * $sheet['width'] }}mm; top: {{ $sheet['top'] + $row * $sheet['height'] }}mm; width: {{ $sheet['width'] }}mm; height: {{ $sheet['height'] }}mm;"><strong>{{ $address['name'] }}</strong>
{{ implode("\n", $address['lines']) }}</div>
            @endif
        @endforeach
    </div>
@endforeach
</body>
</html>
