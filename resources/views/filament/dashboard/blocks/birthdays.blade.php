@if ($group === false)
    <p class="kasmin-block-none">{{ __('dashboard.group_gone') }}</p>
@elseif ($birthdays === [])
    <p class="kasmin-block-none">{{ trans_choice('dashboard.no_birthdays', $days, ['days' => $days]) }}</p>
@else
    <ul class="kasmin-rows">
        @foreach ($birthdays as $b)
            <li @if ($b['today']) data-today @endif>
                <span><a href="{{ $b['url'] }}">{{ $b['name'] }}</a> <small>{{ __('dashboard.turns', ['age' => $b['age']]) }}</small></span>
                <span>{{ $b['today'] ? __('dashboard.today') : $b['on']->isoFormat('dd L') }}</span>
            </li>
        @endforeach
    </ul>
@endif
