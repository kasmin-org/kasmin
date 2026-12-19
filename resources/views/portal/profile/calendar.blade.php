{{-- The personal calendar feed (V14): a secret link for calendar programs, shown once when it is made. --}}
@php($link = app(\App\Support\Calendar\CalendarLinks::class)->of($person))
<h2 class="mb-2 text-lg font-semibold">{{ __('calendar.portal.title') }}</h2>
<p class="mb-2 text-sm">{{ \App\Support\People\Children::text('calendar.portal.hint') }}</p>
@if (session('calendar_link'))
    <div class="mb-2 rounded-xl border border-kasmin-line p-4 text-sm" data-calendar-link>
        <p class="mb-1 font-medium">{{ __('calendar.portal.once') }}</p>
        <input type="text" readonly value="{{ session('calendar_link') }}" aria-label="{{ __('calendar.portal.title') }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3" onfocus="this.select()">
    </div>
@elseif ($link)
    <p class="mb-2 text-sm" data-calendar-active>{{ __('calendar.portal.active', ['date' => $link->created_at?->isoFormat('LL')]) }}@if ($link->last_used_at) {{ __('calendar.portal.used', ['date' => $link->last_used_at->isoFormat('LLL')]) }}@endif</p>
@endif
<form method="post" action="{{ route('portal.profile.calendar') }}" class="mb-2" @if ($link) onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ __('calendar.portal.renew_confirm') }}" @endif>@csrf
    <button class="rounded-lg bg-white px-4 py-2 text-sm font-semibold ring-1 ring-kasmin-field">{{ __($link ? 'calendar.portal.renew' : 'calendar.portal.create') }}</button>
</form>
@if ($link)
    <form method="post" action="{{ route('portal.profile.calendar.revoke') }}" class="mb-6">@csrf
        <button class="underline text-sm">{{ __('calendar.portal.revoke') }}</button>
    </form>
@else
    <div class="mb-6"></div>
@endif
