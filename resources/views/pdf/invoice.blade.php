@php
    $money = fn (int $c) => \App\Models\Invoice::money($c, $invoice->currency);
    $date = fn ($d) => $d ? $d->locale($locale)->translatedFormat($locale === 'de' ? 'd.m.Y' : 'j F Y') : '–';
    $title = $invoice->type === 'credit_note' ? __('finance.credit_note') : __('finance.invoice');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<title>{{ $title }} {{ $invoice->number }}</title>
<style>
@include('pdf.partials.invoice-styles')</style>
</head>
<body>
<div class="footer">{{ $org['footer'] }}</div>
@include('pdf.partials.invoice-content')
</body>
</html>
