<x-filament-panels::page>
    <x-filament::section :heading="$rule">
        <ol class="text-sm">
            @foreach ($dates as $i => $date)
                @php($e = $date['event'])
                <li style="display:flex;flex-wrap:wrap;gap:.25rem 1rem;padding:.45rem 0;border-bottom:1px solid #e5e7eb;{{ $e->ends_at->isPast() || $e->status === 'cancelled' ? 'opacity:.7' : '' }}{{ $e->is($event) ? ';font-weight:600' : '' }}" data-recurrence-date>
                    <span style="min-width:2rem">{{ $i + 1 }}.</span>
                    <span style="min-width:11rem;{{ $e->status === 'cancelled' ? 'text-decoration:line-through' : '' }}">{{ $e->starts_at->isoFormat('dd L LT') }}</span>
                    <span style="flex:1 1 14rem;overflow-wrap:anywhere">
                        @if ($date['url'])<a class="underline" href="{{ $date['url'] }}">{{ $e->title }}</a>@else{{ $e->title }}@endif
                        @if ($date['moved']) <span style="color:var(--kasmin-warn)">· {{ __('calendar.recurrence.moved', ['date' => \Illuminate\Support\Carbon::parse($date['day'])->isoFormat('L')]) }}</span>@endif
                    </span>
                    <span>{{ __('events.event_status.'.$e->status) }}</span>
                    <span style="min-width:9rem">{{ trans_choice('calendar.recurrence.registrations', (int) $e->participations_count, ['count' => (int) $e->participations_count]) }}</span>
                </li>
            @endforeach
        </ol>
    </x-filament::section>
</x-filament-panels::page>
