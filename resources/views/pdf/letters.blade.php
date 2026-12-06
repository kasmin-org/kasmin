{{--
    Letters to print (V10): one letter per recipient, each starting on a new page. The page margins are those of the invoices
    (top 22 mm, left and right 20 mm); the address field is placed absolutely for a window envelope (DIN 5008 form B, ÖNORM A 1080):
    20 mm from the left edge, 45 mm from the top, 85 × 45 mm – the return address in small print in its first 17.7 mm, the
    recipient below. Fold marks at 105 and 210 mm, the hole mark at 148.5 mm. The invoices of a letter follow it on pages of
    their own, as their PDF looks.
--}}
@php
    $dateText = fn ($d) => $d->copy()->locale($locale)->translatedFormat($locale === 'de' ? 'd.m.Y' : 'j F Y');
    $sender = trim($org['name'].' · '.str_replace(["\r\n", "\n"], ', ', trim($org['address'])), ' ·,');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<title>{{ __('letters.title') }}</title>
<style>
@include('pdf.partials.invoice-styles')
    .l-letter { position: relative; }
    .l-break { page-break-before: always; }
    .l-head { position: absolute; top: 0; right: 0; width: 75mm; text-align: right; font-size: 9pt; color: #555; white-space: pre-line; }
    .l-head strong { font-size: 13pt; color: #1da029; }
    .l-window { position: absolute; top: 23mm; left: 0; width: 85mm; height: 45mm; overflow: hidden; }
    .l-sender { height: 12.7mm; padding-top: 5mm; font-size: 7pt; color: #555; text-decoration: underline; white-space: nowrap; overflow: hidden; }
    .l-recipient { font-size: 10.5pt; line-height: 1.25; white-space: pre-line; }
    .l-info { position: absolute; top: 28mm; left: 105mm; width: 65mm; font-size: 9pt; }
    .l-info td { padding: 0 6px 1px 0; vertical-align: top; }
    .l-spacer { height: 76mm; }
    .l-subject { font-size: 12pt; font-weight: bold; margin: 0 0 6mm; }
    .l-body { font-size: 10.5pt; line-height: 1.4; }
    .l-body p { margin: 0 0 3mm; }
    .l-enclosures { margin-top: 8mm; font-size: 9pt; }
    .l-fold { position: absolute; left: -15mm; width: 5mm; border-top: 0.2mm solid #999; }
</style>
</head>
<body>
<div class="footer">{{ $org['footer'] }}</div>
@foreach ($letters as $i => $letter)
    <div class="l-letter{{ $i > 0 ? ' l-break' : '' }}" data-letter="{{ $letter['mail']->id }}">
        <div class="l-fold" style="top: 83mm;"></div>
        <div class="l-fold" style="top: 126.5mm; width: 3mm;"></div>
        <div class="l-fold" style="top: 188mm;"></div>
        <div class="l-head"><strong>{{ $org['name'] }}</strong>
{{ $org['address'] }}
{{ $org['email'] }}{{ $org['website'] ? ' · '.$org['website'] : '' }}</div>
        <div class="l-window">
            <div class="l-sender">{{ $sender }}</div>
            <div class="l-recipient">{{ $letter['address']['name'] }}
{{ implode("\n", $letter['address']['lines']) }}</div>
        </div>
        <table class="l-info"><tr><td>{{ __('letters.date') }}</td><td>{{ $dateText($letter['mail']->created_at ?? \App\Support\LocalTime::now()) }}</td></tr></table>
        <div class="l-spacer"></div>
        <p class="l-subject">{{ $letter['mail']->subject }}</p>
        <div class="l-body">{!! $letter['body'] !!}</div>
        @if ($letter['enclosures'] !== [])
            <p class="l-enclosures"><strong>{{ __('letters.enclosures') }}</strong> {{ implode(', ', $letter['enclosures']) }}</p>
        @endif
    </div>
    @foreach ($letter['invoices'] as $enclosed)
        @php
            $invoice = $enclosed['invoice'];
            $paid = ! $invoice->isMirroringCreditNote() && ($enclosed['paid'] || $invoice->status === 'paid');
            $qr = $enclosed['paid'] ? null : $pdf->qrCode($invoice);
        @endphp
        <div class="l-break">
            @include('pdf.partials.invoice-content', ['invoice' => $invoice, 'paid' => $paid, 'qr' => $qr, 'org' => $org, 'locale' => $locale])
        </div>
    @endforeach
@endforeach
</body>
</html>
