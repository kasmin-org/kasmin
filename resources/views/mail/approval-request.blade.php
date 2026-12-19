@php($items = array_slice($run->plan, 0, 20))
<p>{{ __('automations.mail.greeting', ['name' => $person->fullName()], $locale) }}</p>
<p>{{ \App\Support\View\StrongTrans::make('automations.mail.intro', ['count' => count($run->plan)], ['name' => (string) $run->automation?->label()], $locale) }}
@if ($run->event) ({{ $run->event->title }})@endif</p>
<ul>
@foreach ($items as $item)
    <li>{{ $item['label'] }}@if (! empty($item['details'])) – {{ $item['details'] }}@endif</li>
@endforeach
</ul>
@if (count($run->plan) > count($items))
<p>{{ __('automations.mail.more', ['count' => count($run->plan) - count($items)], $locale) }}</p>
@endif
{{ \App\Support\Mail\MailHtml::buttons([['url' => $url.'?decision=approve', 'label' => __('automations.mail.approve', [], $locale)], ['url' => $url.'?decision=deny', 'label' => __('automations.mail.deny', [], $locale), 'quiet' => true]]) }}
{{ \App\Support\Mail\MailHtml::note(__('automations.mail.note', ['date' => $run->expires_at?->locale($locale)->isoFormat('LLL')], $locale)) }}
