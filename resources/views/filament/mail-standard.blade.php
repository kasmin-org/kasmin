{{-- The shipped text of a mail template as a mail with example data (TemplateStandards::preview). --}}
<div class="text-sm" data-mail-standard>
    <p style="margin-bottom:.5rem">{{ __('admin.mail.standard_hint') }}</p>
    @if ($preview !== null)
        <p style="font-weight:600;margin-bottom:.5rem">{{ $preview['subject'] }}</p>
        {{ $preview['frame'] }}
    @endif
</div>
