<p>{{ __('automations.mail.greeting', ['name' => $person->fullName()], $locale) }}</p>
<p>{{ trans_choice('automations.mail.summary_intro', $new->count() + $old->count(), ['count' => $new->count() + $old->count()], $locale) }}</p>
@foreach ([['runs' => $new, 'title' => null], ['runs' => $old, 'title' => __('automations.mail.summary_older', [], $locale)]] as $group)
    @if ($group['runs']->isNotEmpty())
        @if ($group['title'])<p style="font-weight:600;margin-top:18px;">{{ $group['title'] }}</p>@endif
        @foreach ($group['runs'] as $run)
            @php($items = array_slice($run->plan ?? [], 0, 8))
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px;"><tr><td class="k-ground" style="border:1px solid {{ \App\Support\Mail\MailHtml::LINE }};padding:14px 16px 0;">
                <p style="margin:0 0 6px;"><strong>{{ $run->automation?->label() }}</strong>@if ($run->event) ({{ $run->event->title }})@endif – {{ trans_choice('automations.mail.summary_actions', count($run->plan ?? []), ['count' => count($run->plan ?? [])], $locale) }}</p>
                <ul style="margin:0 0 8px;">
                @foreach ($items as $item)
                    <li>{{ $item['label'] }}@if (! empty($item['details'])) – {{ $item['details'] }}@endif</li>
                @endforeach
                </ul>
                @if (count($run->plan ?? []) > count($items))<p style="margin:0 0 8px;">{{ __('automations.mail.more', ['count' => count($run->plan) - count($items)], $locale) }}</p>@endif
                {{ \App\Support\Mail\MailHtml::buttons([['url' => $url($run).'?decision=approve', 'label' => __('automations.mail.approve', [], $locale)], ['url' => $url($run).'?decision=deny', 'label' => __('automations.mail.deny', [], $locale), 'quiet' => true]]) }}
                {{ \App\Support\Mail\MailHtml::note(__('automations.mail.summary_until', ['date' => $run->expires_at?->locale($locale)->isoFormat('L')], $locale)) }}
            </td></tr></table>
        @endforeach
    @endif
@endforeach
{{ \App\Support\Mail\MailHtml::note(__('automations.mail.summary_note', [], $locale)) }}
