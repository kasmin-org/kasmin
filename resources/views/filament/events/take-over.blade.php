{{-- What becomes of the people ticked in a role of a copied event (S12): places, waitlist, and who cannot come along and why (CopyEventAction). --}}
@php
    $named = 30;
    $entries = collect($part['entries']);
    $places = $entries->where('result', 'place')->count();
    $late = $entries->where('result', 'waitlist')->where('waited', false);
    $waiting = $entries->where('result', 'waitlist')->where('waited', true)->count();
    $never = $entries->whereNotNull('reason')->whereNotIn('reason', \App\Support\Events\TakeOver::BY_CHOICE);
    $names = fn ($people) => $people->take($named)->map(fn ($e) => $e['person']->fullName())->implode(', ').($people->count() > $named ? ' '.__('events.offer_many.more', ['count' => $people->count() - $named]) : '');
@endphp
<div role="status" class="rounded-lg border border-gray-200 p-3 text-sm dark:border-white/10" data-take-over="{{ $part['role']->role_key }}">
    <p class="font-medium">{{ $part['places'] === null ? trans_choice('events.take_over.unlimited', $places, ['count' => $places]) : trans_choice('events.take_over.places', $places, ['count' => $places, 'places' => $part['places']]) }}</p>
    @if ($late->isNotEmpty())
        <p class="mt-1" style="color:var(--kasmin-warn)">{{ trans_choice('events.take_over.no_place', $late->count(), ['count' => $late->count()]) }} {{ $names($late) }}</p>
    @endif
    @if ($waiting > 0)
        <p class="mt-1">{{ trans_choice('events.take_over.waiting', $waiting, ['count' => $waiting]) }}</p>
    @endif
    @if ($never->isNotEmpty())
        <p class="mt-2 font-medium">{{ __('events.take_over.never') }}</p>
        <ul class="list-disc ps-5">
            @foreach ($never->take($named) as $e)<li>{{ $e['person']->fullName() }}: {{ __('events.take_over.reasons.'.$e['reason']) }}</li>@endforeach
            @if ($never->count() > $named)<li>{{ __('events.offer_many.more', ['count' => $never->count() - $named]) }}</li>@endif
        </ul>
    @endif
</div>
