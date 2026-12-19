{{-- The list of dates for the website of the organisation (V14): upcoming events with a public page, by month. --}}
@extends('layouts.plain')
@section('title', $title)
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">{{ $title }}</h1>
    @forelse ($months as $month => $events)
        <h2 class="mb-2 mt-4 text-lg font-semibold">{{ \Illuminate\Support\Carbon::parse($month.'-01')->isoFormat('MMMM YYYY') }}</h2>
        <ul class="text-sm" data-calendar-month="{{ $month }}">
            @foreach ($events as $event)
                @php($cancelled = $event->status === 'cancelled')
                @php($organiser = \App\Support\Events\Organisers::name($event))
                <li class="border-b border-kasmin-line py-2" data-calendar-event @if ($cancelled) data-cancelled @endif>
                    <p class="font-semibold" @if ($cancelled) style="text-decoration:line-through" @endif>
                        {{ $event->starts_at->isoFormat('dd L LT') }}@if (! $event->starts_at->isSameDay($event->ends_at)) – {{ $event->ends_at->isoFormat('dd L') }}@endif
                        · <a class="underline" href="{{ route('public.event', $event->public_id) }}" target="_top">{{ $event->title }}</a>
                    </p>
                    @if ($cancelled)<p class="font-semibold text-red-800">{{ __('events.event_status.cancelled') }}</p>@endif
                    @if ($event->location)<p>{{ $event->location }}@if ($event->address), {{ $event->address }}@endif</p>@endif
                    @if ($organiser)<p class="text-kasmin-muted">{{ __('calendar.organiser.label') }}: {{ $organiser }}</p>@endif
                    @if ($event->status === 'open')<p class="text-kasmin-muted">{{ __('events.event_status.open') }}@if ($event->waitlistOnly()) · {{ __('events.waitlist_only') }}@endif</p>@endif
                </li>
            @endforeach
        </ul>
    @empty
        <p class="text-sm" role="status">{{ __('calendar.feed.none') }}</p>
    @endforelse
    <p class="mt-6 text-sm"><a class="underline" href="{{ $feed }}" data-calendar-feed>{{ __('calendar.feed.subscribe') }}</a> · {{ __('calendar.feed.subscribe_hint') }}</p>
@endsection
