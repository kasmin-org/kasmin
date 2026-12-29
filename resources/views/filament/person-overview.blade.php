@php
    $o = app(\App\Support\People\Overview::class)->person($getRecord(), auth()->user());
    $links = fn (array $items) => collect($items)->map(fn ($i) => '<a class="underline" href="'.e($i['url']).'">'.e($i['name']).'</a>')->implode(', ');
    $row = 'display:flex;flex-wrap:wrap;gap:0 1rem;padding:.25rem 0;border-bottom:1px solid rgba(0,0,0,.06)';
    $dt = 'font-weight:600;flex:0 0 11rem';
    $dd = 'flex:1 1 14rem;min-width:0;overflow-wrap:anywhere';
@endphp
<div class="text-sm" data-person-overview>
    @if (\App\Support\People\Children::used())
        @if ($o['guardians'] !== [])
            <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('people.guardianship.title') }}</div><div style="{{ $dd }}">{!! $links($o['guardians']) !!}</div></div>
        @endif
        @if ($o['children'] !== [])
            <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.person.children') }}</div><div style="{{ $dd }}">{!! $links($o['children']) !!}</div></div>
        @endif
    @endif
    {{-- Only what there is: an empty row says nothing. --}}
    @if (filled($o['roles']))
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.overview.roles') }}</div><div style="{{ $dd }}">{{ collect($o['roles'])->map(fn ($r) => \App\Models\Role::query()->where('key', $r)->first()?->label() ?? $r)->implode(', ') }}</div></div>
    @endif
    @if (filled($o['groups']))
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.group.plural') }}</div><div style="{{ $dd }}">{{ implode(', ', $o['groups']) }}</div></div>
    @endif
    @if (filled($o['events']))
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.event.plural') }}</div><div style="{{ $dd }}">
            @foreach ($o['events'] as $e)
                <div>@if ($e['url'])<a class="underline" href="{{ $e['url'] }}">{{ $e['title'] }}</a>@else{{ $e['title'] }}@endif · {{ $e['role'] }} · {{ __('events.status.'.$e['status']) }}</div>
            @endforeach
        </div></div>
    @endif
    @if (filled($o['invoices']))
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('finance.invoices') }}</div><div style="{{ $dd }}">
            @foreach ($o['invoices'] as $i)
                <div><a class="underline" href="{{ $i['url'] }}">{{ $i['number'] }}</a> · {{ $i['total'] }} · {{ __('finance.status.'.$i['status']) }}</div>
            @endforeach
        </div></div>
    @endif
    @if (filled($o['consents']))
        <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('privacy.consents') }}</div><div style="{{ $dd }}">
            @foreach ($o['consents'] as $c)
                <div>{{ $c['kind'] }}: {{ $c['granted'] ? __('admin.overview.yes') : __('admin.overview.no') }} · {{ $c['at']?->isoFormat('L') }}</div>
            @endforeach
        </div></div>
    @endif
    <div style="{{ $row }}"><div style="{{ $dt }}">{{ __('admin.overview.login') }}</div><div style="{{ $dd }}">
        @php($login = $o['login'])
        <div data-login-status="{{ $login['refusal'] ?? 'allowed' }}">{{ $login['allowed'] ? __('people.login.status.allowed') : __('people.login.status.'.$login['refusal']) }}</div>
        @foreach ($login['addresses'] as $address)
            <div>{{ $address['address'] }} · {{ $address['confirmed'] ? __('people.login.confirmed') : __('people.login.not_confirmed') }}</div>
        @endforeach
        @if ($login['locked'])
            <div style="color:var(--kasmin-bad)">{{ __('people.login.locked_since', ['date' => $login['locked']['at']->isoFormat('LLL')]) }}@if ($login['locked']['by']) · {{ $login['locked']['by'] }}@endif @if ($login['locked']['reason']) · {{ $login['locked']['reason'] }}@endif</div>
        @endif
        <div>{{ __('admin.overview.last_login') }}: {{ $login['last']?->isoFormat('LLL') ?? __('admin.overview.never') }}</div>
    </div></div>
</div>
