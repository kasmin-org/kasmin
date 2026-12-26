@php($oneForm = collect($forms)->pluck('form')->unique()->count() <= 1)
@if ($forms === [])<p class="kasmin-block-none">{{ __('dashboard.no_forms') }}</p>@endif
<ul class="kasmin-rows">
    @foreach ($forms as $s)
        <li>
            <span>{{ $s['event'] }}@unless ($oneForm) · {{ $s['form'] }}@endunless</span>
            {{-- Who is still missing leads to the list with the names, for who may see it. --}}
            <span><span style="color:var(--kasmin-good)">{{ $s['confirmed'] }} {{ __('dashboard.confirmed') }}</span>, @if ($s['missing'] > 0 && \App\Support\Lists\EventLists::mayView(auth()->user(), 'missing', $s['id']))<a href="{{ \App\Filament\Resources\Events\EventResource::getUrl('lists', ['record' => $s['id'], 'list' => 'missing']) }}" style="color:var(--kasmin-warn)">{{ $s['missing'] }} {{ __('dashboard.missing') }}</a>@else<span @if ($s['missing'] > 0) style="color:var(--kasmin-warn)" @endif>{{ $s['missing'] }} {{ __('dashboard.missing') }}</span>@endif@if ($s['changed'] > 0), {{ $s['changed'] }} {{ __('dashboard.changed') }}@endif</span>
        </li>
    @endforeach
</ul>
