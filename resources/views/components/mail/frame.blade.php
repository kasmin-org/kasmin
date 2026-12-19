{{--
    The frame of every mail (N11, 30): the colour and the logo of the organisation on top, the content on white, the footer below.
    Tables with the old attributes, because the classic Outlook ignores widths, paddings and backgrounds of div (MailHtml); the
    comments "if mso" are read by it alone. The logo has its size in the attributes – Outlook ignores max-width.
--}}
@props(['title' => null, 'locale' => app()->getLocale(), 'footer' => null])
@php
    use App\Support\Mail\{Composer, MailHtml, MailImages, Placeholders};
    $organisation = Placeholders::organisationName();
    $logo = MailImages::logo();
    $colour = Composer::colour();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $title ?? $organisation }}</title>
<!--[if mso]><style>p, li, td, a, h1, h2, h3, div, span { font-family: Arial, sans-serif !important; } table { border-collapse: collapse; }</style><![endif]-->
<style>
.k-link > :first-child { margin-top: 0 !important; }
h1, h2, h3 { line-height: 1.3; }
@media (prefers-color-scheme: dark) {
    .k-page { background-color: #131714 !important; }
    .k-card { background-color: #1b211c !important; }
    .k-ground { background-color: #262d27 !important; border-color: #39423a !important; }
    .k-ink, .k-card { color: #eef2ee !important; }
    .k-muted { color: #b3beb4 !important; }
    .k-link a:not([style]) { color: #8ddb95 !important; }
}
</style>
</head>
<body class="k-page" style="margin:0;padding:0;background-color:{{ MailHtml::GROUND }};-webkit-text-size-adjust:100%;">
<table role="presentation" class="k-page" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ MailHtml::GROUND }}" style="background-color:{{ MailHtml::GROUND }};">
<tr><td align="center" style="padding:24px 12px;">
<!--[if mso]><table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" class="k-card" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width:560px;background-color:#ffffff;border-radius:8px;">
<tr><td height="4" bgcolor="{{ $colour }}" style="height:4px;line-height:4px;font-size:0;background-color:{{ $colour }};border-radius:8px 8px 0 0;">&nbsp;</td></tr>
<tr><td align="left" class="k-ink" style="padding:24px 28px 0;font-family:{{ MailHtml::FONT }};font-size:18px;line-height:24px;font-weight:600;color:{{ MailHtml::INK }};">
@if ($logo !== null)<img src="{{ $logo['url'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ $organisation }}" style="display:block;border:0;width:{{ $logo['width'] }}px;height:{{ $logo['height'] }}px;">@else{{ $organisation }}@endif
</td></tr>
<tr><td align="left" class="k-ink k-link" style="padding:16px 28px 24px;font-family:{{ MailHtml::FONT }};font-size:16px;line-height:1.5;color:{{ MailHtml::INK }};">
{{ $slot }}
</td></tr>
</table>
@if ($footer !== null && trim((string) $footer) !== '')
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
<tr><td align="center" class="k-muted" style="padding:16px 12px 0;font-family:{{ MailHtml::FONT }};font-size:13px;line-height:19px;color:{{ MailHtml::MUTED }};">
{{ $footer }}
</td></tr>
</table>
@endif
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>
