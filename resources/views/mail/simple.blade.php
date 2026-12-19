{{--
    Every mail about a login or an address (LoginLinkMail, ConfirmAddressMail, ConfirmSignUpMail …): a greeting or text, the button, a
    one-time code, a note. The same parts as simple-text, in the same order.
--}}
@php($paragraph = 'margin:0 0 14px;')
<x-mail.frame>
@foreach ((array) $text as $line)<p style="{{ $paragraph }}">{{ $line }}</p>
@endforeach
@if ($url){{ \App\Support\Mail\MailHtml::button($url, $button) }}@endif
@if (! empty($code)){{ \App\Support\Mail\MailHtml::code($codeLabel, $code) }}
<p style="{{ $paragraph }}">{{ $codeWhere }}</p>@endif
{{ \App\Support\Mail\MailHtml::note($note) }}
@if ($url){{ \App\Support\Mail\MailHtml::address(__('mail.button_hint'), $url) }}@endif
</x-mail.frame>
