{{-- One card per event series with its next event. --}}
@php($money = fn (int $c) => \App\Models\Invoice::money($c))
@if ($blocks === [])
    <p class="kasmin-block-none">{{ __('dashboard.no_events') }}</p>
@else
    <div class="kasmin-events">
        @foreach ($blocks as $b)
            <article class="text-sm">
                {{-- The title leads to the registrations of the event (who may open it), the most frequent task. --}}
                @php($registrationsUrl = \App\Support\Auth\Permissions::currentEvent($b['id']) || \App\Support\Auth\Permissions::current('finance') ? \App\Filament\Resources\Events\EventResource::getUrl('registrations', ['record' => $b['id']]) : null)
                <h4 class="text-base font-semibold">@if ($registrationsUrl)<a href="{{ $registrationsUrl }}">{{ $b['title'] }}</a>@else{{ $b['title'] }}@endif</h4>
                <p class="kasmin-block-small">
                    {{ $b['series'] ?? __('dashboard.no_series') }} ·
                    @if ($b['days'] > 0) {{ trans_choice('dashboard.in_days', $b['days'], ['days' => $b['days']]) }}
                    @elseif ($b['days'] === 0) {{ __('dashboard.today') }}
                    @else {{ $b['starts_at']->isoFormat('LL') }} @endif
                </p>
                <dl>
                    <div><dt>{{ __('dashboard.registrations') }}</dt><dd>@if ($registrationsUrl)<a href="{{ $registrationsUrl }}" class="underline" data-registrations-link>{{ $b['registrations'] }}</a>@else{{ $b['registrations'] }}@endif</dd></div>
                    <div><dt>{{ __('dashboard.waitlist') }}</dt><dd>{{ $b['waitlist'] }}</dd></div>
                    <div><dt>{{ __('dashboard.open_places') }}</dt><dd>{{ $b['open_places'] ?? '∞' }}</dd></div>
                    <div><dt>{{ __('dashboard.reserve_left') }}</dt><dd>{{ $b['reserve_left'] }}</dd></div>
                </dl>
                @if (count($b['roles']) > 1)
                    <p class="kasmin-block-small">
                        {{-- Written out, no "19/20 (+26)". --}}
                        @foreach ($b['roles'] as $r){{ $r['capacity'] !== null ? __('dashboard.role_line', ['role' => $r['role'], 'occupied' => $r['occupied'], 'capacity' => $r['capacity']]) : __('dashboard.role_line_open', ['role' => $r['role'], 'occupied' => $r['occupied']]) }}{{ $r['waitlist'] ? ', '.trans_choice('dashboard.role_waitlist', $r['waitlist'], ['count' => $r['waitlist']]) : '' }}@if (! $loop->last) · @endif @endforeach
                    </p>
                @endif
                @if ($b['bus_summary'])
                    <p class="kasmin-event-bus" data-bus @if (($b['bus']['over'] ?? 0) > 0) data-over @endif>{{ $b['bus_summary'] }}</p>
                @endif
                <h5>{{ __('dashboard.latest') }}</h5>
                <ul>
                    @forelse ($b['latest'] as $l)
                        <li>{{ $l['name'] }} <small>· {{ $l['role'] }} · {{ __('events.status.'.$l['status']) }} · {{ $l['at']->diffForHumans() }}</small></li>
                    @empty
                        <li class="kasmin-block-none">{{ __('dashboard.no_registrations') }}</li>
                    @endforelse
                </ul>
                @isset($b['finance'])
                    <h5>{{ __('dashboard.invoices') }}</h5>
                    <p>
                        <span style="color:var(--kasmin-good)">{{ __('dashboard.paid') }} {{ $b['finance']['paid']['count'] }} ({{ $money($b['finance']['paid']['cents']) }})</span> ·
                        {{ __('dashboard.open') }} {{ $b['finance']['open']['count'] }} ({{ $money($b['finance']['open']['cents']) }}) ·
                        <span style="color:var(--kasmin-bad)">{{ __('dashboard.overdue') }} {{ $b['finance']['overdue']['count'] }} ({{ $money($b['finance']['overdue']['cents']) }})</span>
                    </p>
                @endisset
            </article>
        @endforeach
    </div>
@endif
