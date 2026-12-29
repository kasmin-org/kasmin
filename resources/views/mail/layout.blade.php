{{-- A mail made of a template, or a notification: its text between the marks (MailBody), the footer of the organisation and the links. --}}
@php($footer = trim((string) \App\Support\Settings::get('organisation_footer')))
<x-mail.frame :title="$subject" :locale="$locale">
{!! \App\Support\Mail\MailBody::START !!}{!! $body !!}{!! \App\Support\Mail\MailBody::END !!}
<x-slot:footer>
@if ($footer !== '')<p style="margin:0 0 10px;">{!! nl2br(e($footer)) !!}</p>@endif
@if ($unsubscribe ?? null)<p style="margin:0 0 10px;">{{ __('newsletter.footer', [], $locale) }} <a href="{{ $unsubscribe }}" class="k-muted" style="color:{{ \App\Support\Mail\MailHtml::MUTED }};">{{ __('newsletter.footer_link', [], $locale) }}</a></p>@endif
@if ($preferences)<p style="margin:0;">{{ __('mail.footer_preferences', [], $locale) }}: <a href="{{ $preferences }}" class="k-muted" style="color:{{ \App\Support\Mail\MailHtml::MUTED }};">{{ __('mail.footer_link', [], $locale) }}</a></p>@endif
</x-slot:footer>
</x-mail.frame>
