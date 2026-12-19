{{-- N11: what "Offer places" would do now – free places, who gets an offer, who is left out and why (App\Filament\Support\OfferPlacesAction). --}}
@php($named = 30)
<div role="status" class="rounded-lg border border-gray-200 p-3 text-sm dark:border-white/10" data-offer-preview>
    @if ($count > \App\Support\Events\Offers::MAX)
        <p class="font-medium">{{ __('events.offer_many.too_many', ['max' => \App\Support\Events\Offers::MAX]) }}</p>
    @elseif ($plan === null)
        <p>{{ __('events.offer_many.choose_first') }}</p>
    @else
        @php($offers = collect($plan['people'])->whereNull('reason')->map(fn ($p) => $p['person']->fullName())->values())
        @php($skipped = collect($plan['people'])->whereNotNull('reason')->values())
        <p>{{ $plan['free'] === null ? __('events.offer_many.unlimited') : trans_choice('events.offer_many.free', $plan['free'], ['count' => $plan['free']]) }}
            @if ($plan['waiting'] > 0) {{ trans_choice('events.offer_many.waiting', $plan['waiting'], ['count' => $plan['waiting']]) }} @endif</p>
        <p class="mt-2 font-medium" data-offer-count="{{ $plan['offers'] }}">{{ trans_choice('events.offer_many.offers', $plan['offers'], ['count' => $plan['offers']]) }}</p>
        @if ($offers->isNotEmpty())
            <p>{{ $offers->take($named)->implode(', ') }}@if ($offers->count() > $named) {{ __('events.offer_many.more', ['count' => $offers->count() - $named]) }}@endif</p>
        @endif
        @if ($skipped->isNotEmpty())
            <p class="mt-2 font-medium">{{ trans_choice('events.offer_many.skipped', $skipped->count(), ['count' => $skipped->count()]) }}</p>
            <ul class="list-disc ps-5">
                @foreach ($skipped->take($named) as $p)<li>{{ $p['person']->fullName() }}: {{ __('events.offer_skipped.'.$p['reason']) }}</li>@endforeach
                @if ($skipped->count() > $named)<li>{{ __('events.offer_many.more', ['count' => $skipped->count() - $named]) }}</li>@endif
            </ul>
        @endif
    @endif
</div>
