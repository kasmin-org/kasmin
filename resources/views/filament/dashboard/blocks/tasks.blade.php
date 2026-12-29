{{-- Only what is to do: warnings (bus overbooked, registration closing soon) first, then the rows with a number above 0. --}}
<ul class="kasmin-rows">
    @foreach ($warnings as $w)
        <li data-warning><span><x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-5 w-5 shrink-0" /><a href="{{ \App\Filament\Resources\Events\EventResource::getUrl('registrations', ['record' => $w['event']]) }}">{{ $w['text'] }}</a></span></li>
    @endforeach
    @foreach ($tasks as $task)
        <li data-todo="{{ $task['key'] }}"><a href="{{ $task['url'] }}">{{ __('dashboard.todo.'.$task['key']) }}</a><strong>{{ $task['count'] }}</strong></li>
    @endforeach
</ul>
@if ($warnings === [] && $tasks === [])
    <p class="kasmin-block-none" data-all-done>{{ __('dashboard.all_done') }}</p>
@else
    <p class="kasmin-block-small">{{ __('dashboard.rest_done') }}</p>
@endif
