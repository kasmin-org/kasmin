@php
    $o = app(\App\Support\People\Overview::class)->person($getRecord(), auth()->user());
    $links = fn (array $items) => collect($items)->map(fn ($i) => '<a class="underline" href="'.e($i['url']).'">'.e($i['name']).'</a>')->implode(', ');
    $row = 'display:flex;flex-wrap:wrap;gap:0 1rem;padding:.25rem 0;border-bottom:1px solid rgba(0,0,0,.06)';
    $dt = 'font-weight:600;flex:0 0 11rem';
    $dd = 'flex:1 1 14rem;min-width:0;overflow-wrap:anywhere';
@endphp
<div class="text-sm" data-person-overview>
    @if (\App\Support\People\Children::used())
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.person.guardians') }}</div><div style="{{ $dd }}">{!! $links($o['guardians']) ?: '–' !!}</div></div>
        @if ($o['payer'])<div style="{{ $row }}"><div style="{{ $dt }}">{{ __('people.payer.label') }}</div><div style="{{ $dd }}">{!! $links([$o['payer']]) !!}</div></div>@endif
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.person.children') }}</div><div style="{{ $dd }}">{!! $links($o['children']) ?: '–' !!}</div></div>
    @endif
    <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.overview.roles') }}</div><div style="{{ $dd }}">{{ collect($o['roles'])->map(fn ($r) => \App\Models\Role::query()->where('key', $r)->first()?->label() ?? $r)->implode(', ') ?: '–' }}</div></div>
    <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.group.plural') }}</div><div style="{{ $dd }}">{{ implode(', ', $o['groups']) ?: '–' }}</div></div>
    <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.overview.memberships') }}</div><div style="{{ $dd }}">{{ implode(', ', $o['memberships']) ?: '–' }}</div></div>
    @if ($o['events'] !== null)
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.event.plural') }}</div><div style="{{ $dd }}">
            @forelse ($o['events'] as $e)
                <div>@if ($e['url'])<a class="underline" href="{{ $e['url'] }}">{{ $e['title'] }}</a>@else{{ $e['title'] }}@endif · {{ __('events.roles.'.$e['role']) }} · {{ __('events.status.'.$e['status']) }}</div>
            @empty – @endforelse
        </div></div>
    @endif
    @if ($o['invoices'] !== null)
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('finance.invoices') }}</div><div style="{{ $dd }}">
            @forelse ($o['invoices'] as $i)
                <div><a class="underline" href="{{ $i['url'] }}">{{ $i['number'] }}</a> · {{ $i['total'] }} · {{ __('finance.status.'.$i['status']) }}</div>
            @empty – @endforelse
        </div></div>
    @endif
    @if ($o['consents'] !== null)
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('privacy.consents') }}</div><div style="{{ $dd }}">
            @forelse ($o['consents'] as $c)
                <div>{{ $c['kind'] }}: {{ $c['granted'] ? __('admin.overview.yes') : __('admin.overview.no') }} · {{ $c['at']?->isoFormat('L') }}</div>
            @empty – @endforelse
        </div></div>
    @endif
    <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.overview.login') }}</div><div style="{{ $dd }}">
        @php($login = $o['login'])
        <div data-login-status="{{ $login['refusal'] ?? 'allowed' }}">{{ $login['allowed'] ? __('people.login.status.allowed') : __('people.login.status.'.$login['refusal']) }}</div>
        @foreach ($login['addresses'] as $address)
            <div>{{ $address['address'] }} · {{ $address['confirmed'] ? __('people.login.confirmed') : __('people.login.not_confirmed') }}</div>
        @endforeach
        @if ($login['locked'])
            <div style="color:#b91c1c">{{ __('people.login.locked_since', ['date' => $login['locked']['at']->isoFormat('LLL')]) }}@if ($login['locked']['by']) · {{ $login['locked']['by'] }}@endif @if ($login['locked']['reason']) · {{ $login['locked']['reason'] }}@endif</div>
        @endif
        @if ($login['early'])
            <div>{{ __('people.login.early_since', ['date' => $login['early']->isoFormat('LL')]) }}</div>
        @endif
        <div>{{ __('admin.overview.last_login') }}: {{ $login['last']?->isoFormat('LLL') ?? __('admin.overview.never') }} · {{ __('admin.overview.second_factor') }}: {{ $login['second_factor'] ? __('admin.overview.yes') : __('admin.overview.no') }}</div>
    </div></div>
</div>
