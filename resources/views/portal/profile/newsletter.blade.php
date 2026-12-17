{{-- The newsletter switch (R26): shown while the newsletter is on, or to unsubscribe while somebody is still subscribed. --}}
@php($subscribed = \App\Support\Mail\Newsletter::subscribed($person))
@if (\App\Support\Mail\Newsletter::enabled() || $subscribed)
    <h2 class="mb-2 text-lg font-semibold">{{ __('newsletter.portal_title') }}</h2>
    <p class="mb-2 text-sm" data-newsletter>{{ __($subscribed ? 'newsletter.portal_on' : 'newsletter.portal_off') }}</p>
    <form method="post" action="{{ route('portal.profile.newsletter') }}" class="mb-6">@csrf
        <input type="hidden" name="subscribed" value="{{ $subscribed ? '0' : '1' }}">
        <button class="rounded-lg bg-white px-4 py-2 text-sm font-semibold ring-1 ring-kasmin-field">{{ __($subscribed ? 'newsletter.unsubscribe' : 'newsletter.subscribe') }}</button>
    </form>
@endif
