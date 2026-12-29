@if ($registrations === [])
    <p class="kasmin-block-none">{{ trans_choice('dashboard.no_new_registrations', $days, ['days' => $days]) }}</p>
@else
    <p class="kasmin-block-small">{{ trans_choice('dashboard.new_registrations', $count, ['count' => $count]) }} {{ trans_choice('dashboard.last_days', $days, ['days' => $days]) }}</p>
    <ul class="kasmin-rows">
        @foreach ($registrations as $r)
            <li>
                <span>{{ $r['name'] }}</span><span>{{ $r['at']->diffForHumans() }}</span>
                <small>@if ($r['url'])<a href="{{ $r['url'] }}">{{ $r['event'] }}</a> · @endif{{ $r['role'] }} · {{ __('events.status.'.$r['status']) }}</small>
            </li>
        @endforeach
    </ul>
@endif
