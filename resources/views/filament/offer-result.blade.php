{{-- N11: the result of "Offer places" for each person that needs a look: left out (and why), or without an address for the mail. --}}
@php($named = 30)
@php($skipped = $results->whereNotNull('reason')->values())
@php($unreached = $results->filter(fn ($r) => $r['reason'] === null && $r['mails'] === 0)->values())
@if ($skipped->isNotEmpty())
    <p>{{ trans_choice('events.offer_many.skipped_done', $skipped->count(), ['count' => $skipped->count()]) }}</p>
    <ul>@foreach ($skipped->take($named) as $r)<li>{{ $r['person']->fullName() }}: {{ __('events.offer_skipped.'.$r['reason']) }}</li>@endforeach
        @if ($skipped->count() > $named)<li>{{ __('events.offer_many.more', ['count' => $skipped->count() - $named]) }}</li>@endif</ul>
@endif
@if ($unreached->isNotEmpty())
    <p>{{ __('events.offer_many.unreached') }}</p>
    <p>{{ $unreached->take($named)->map(fn ($r) => $r['person']->fullName())->implode(', ') }}@if ($unreached->count() > $named) {{ __('events.offer_many.more', ['count' => $unreached->count() - $named]) }}@endif</p>
@endif
