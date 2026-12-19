@php
    $money = fn (int $c) => \App\Models\Invoice::money($c);
    $grid = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:1rem';
@endphp
<x-filament-widgets::widget>
    @if ($blocks === [])
        <x-filament::section>{{ __('dashboard.no_events') }}</x-filament::section>
    @else
        <div style="{{ $grid }}">
            @foreach ($blocks as $b)
                <x-filament::section>
                    {{-- G26: the title leads to the registrations of the event (who may open it), the most frequent task. --}}
                    @php($registrationsUrl = \App\Support\Auth\Permissions::currentEvent($b['id']) || \App\Support\Auth\Permissions::current('finance') ? \App\Filament\Resources\Events\EventResource::getUrl('registrations', ['record' => $b['id']]) : null)
                    <x-slot name="heading">
                        @if ($registrationsUrl)<a href="{{ $registrationsUrl }}">{{ $b['title'] }}</a>@else{{ $b['title'] }}@endif
                    </x-slot>
                    <x-slot name="description">
                        {{ $b['series'] ?? __('dashboard.no_series') }} ·
                        @if ($b['days'] > 0) {{ trans_choice('dashboard.in_days', $b['days'], ['days' => $b['days']]) }}
                        @elseif ($b['days'] === 0) {{ __('dashboard.today') }}
                        @else {{ $b['starts_at']->isoFormat('LL') }} @endif
                    </x-slot>
                    <dl style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.5rem 1rem" class="text-sm">
                        <div><dt class="text-gray-500">{{ __('dashboard.registrations') }}</dt><dd class="text-xl font-semibold">@if ($registrationsUrl)<a href="{{ $registrationsUrl }}" class="underline" data-registrations-link>{{ $b['registrations'] }}</a>@else{{ $b['registrations'] }}@endif</dd></div>
                        <div><dt class="text-gray-500">{{ __('dashboard.waitlist') }}</dt><dd class="text-xl font-semibold">{{ $b['waitlist'] }}</dd></div>
                        <div><dt class="text-gray-500">{{ __('dashboard.open_places') }}</dt><dd class="text-xl font-semibold">{{ $b['open_places'] ?? '∞' }}</dd></div>
                        <div><dt class="text-gray-500">{{ __('dashboard.reserve_left') }}</dt><dd class="text-xl font-semibold">{{ $b['reserve_left'] }}</dd></div>
                    </dl>
                    @if (count($b['roles']) > 1)
                        <p class="mt-2 text-xs text-gray-500">
                            {{-- G22: written out, no "19/20 (+26)". --}}
                            @foreach ($b['roles'] as $r){{ $r['capacity'] !== null ? __('dashboard.role_line', ['role' => $r['role'], 'occupied' => $r['occupied'], 'capacity' => $r['capacity']]) : __('dashboard.role_line_open', ['role' => $r['role'], 'occupied' => $r['occupied']]) }}{{ $r['waitlist'] ? ', '.trans_choice('dashboard.role_waitlist', $r['waitlist'], ['count' => $r['waitlist']]) : '' }}@if (! $loop->last) · @endif @endforeach
                        </p>
                    @endif
                    @if ($b['bus_summary'])
                        <p class="mt-3 rounded-lg p-2 text-sm" data-bus style="{{ ($b['bus']['over'] ?? 0) > 0 ? 'background:#fde2e2;color:#7f1d1d;font-weight:600' : 'background:rgba(128,128,128,.12)' }}">{{ $b['bus_summary'] }}</p>
                    @endif
                    <h4 class="mt-4 mb-1 text-sm font-semibold">{{ __('dashboard.latest') }}</h4>
                    <ul class="text-sm">
                        @forelse ($b['latest'] as $l)
                            <li>{{ $l['name'] }} <span class="text-gray-500">· {{ $l['role'] }} · {{ __('events.status.'.$l['status']) }} · {{ $l['at']->diffForHumans() }}</span></li>
                        @empty
                            <li class="text-gray-500">{{ __('dashboard.no_registrations') }}</li>
                        @endforelse
                    </ul>
                    @isset($b['finance'])
                        <h4 class="mt-4 mb-1 text-sm font-semibold">{{ __('dashboard.invoices') }}</h4>
                        <p class="text-sm">
                            <span style="color:var(--kasmin-good)">{{ __('dashboard.paid') }} {{ $b['finance']['paid']['count'] }} ({{ $money($b['finance']['paid']['cents']) }})</span> ·
                            {{ __('dashboard.open') }} {{ $b['finance']['open']['count'] }} ({{ $money($b['finance']['open']['cents']) }}) ·
                            <span style="color:var(--kasmin-bad)">{{ __('dashboard.overdue') }} {{ $b['finance']['overdue']['count'] }} ({{ $money($b['finance']['overdue']['cents']) }})</span>
                        </p>
                    @endisset
                </x-filament::section>
            @endforeach
        </div>
    @endif
</x-filament-widgets::widget>
