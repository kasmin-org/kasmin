@if ($automations['upcoming'] === [])<p class="kasmin-block-none">{{ __('dashboard.no_automations') }}</p>@endif
<ul class="kasmin-rows">
    @foreach ($automations['upcoming'] as $u)
        <li><span>{{ $u['name'] }}@if ($u['event']) <small>{{ $u['event'] }}</small>@endif</span><span>{{ $u['at']->isoFormat('dd L LT') }}</span></li>
    @endforeach
    @if ($automations['failed'] > 0)<li data-bad><span>{{ trans_choice('dashboard.failed_runs', $automations['failed'], ['count' => $automations['failed']]) }}</span></li>@endif
</ul>
