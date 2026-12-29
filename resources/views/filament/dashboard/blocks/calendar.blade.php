@if ($events === [])
    <p class="kasmin-block-none">{{ trans_choice('dashboard.no_dates', $days, ['days' => $days]) }}</p>
@else
    <ul class="kasmin-rows">
        @foreach ($events as $e)
            <li>
                <span><a href="{{ $e['url'] }}">{{ $e['title'] }}</a>@if (filled($e['location'])) <small>{{ $e['location'] }}</small>@endif</span>
                <span>{{ $e['starts_at']->isoFormat('dd L') }}@unless ($e['starts_at']->isSameDay($e['ends_at'])) – {{ $e['ends_at']->isoFormat('L') }}@endunless</span>
            </li>
        @endforeach
    </ul>
    @if ($more)<p class="kasmin-block-small"><a href="{{ \App\Filament\Pages\CalendarPage::getUrl() }}">{{ __('dashboard.all_dates') }}</a></p>@endif
@endif
