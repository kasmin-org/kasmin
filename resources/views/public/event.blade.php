@extends('layouts.plain')
@section('title', $event->title)
@section('content')
    @if ($event->image_path)<img src="{{ route('public.event.image', $event->public_id) }}" alt="" class="mb-4 w-full rounded-xl">@endif
    <h1 class="text-2xl font-semibold">{{ $event->title }}</h1>
    <p class="text-kasmin-muted">{{ $event->starts_at->isoFormat('LLL') }} – {{ $event->ends_at->isoFormat('LLL') }}</p>
    @if ($event->status === 'cancelled')<p class="mt-2 font-semibold text-red-800" role="status" data-cancelled>{{ __('calendar.public.cancelled') }}</p>@endif
    @if ($organiser = \App\Support\Events\Organisers::name($event))<p class="text-sm">{{ __('calendar.organiser.label') }}: {{ $organiser }}</p>@endif
    @if ($event->location)<p>{{ $event->location }}@if ($event->address), {{ $event->address }}@endif
        @if ($event->map_url) · <a class="underline" href="{{ $event->map_url }}" target="_blank" rel="noopener">{{ __('admin.event.map') }}</a>@endif</p>@endif
    @if ($event->description)<p class="mt-4 whitespace-pre-line">{{ $event->description }}</p>@endif
    <ul class="mt-4 space-y-1">
        @foreach ($event->roles->where('registered_by', '!=', 'admin') as $role)
            @php($left = $role->directLeft())
            <li><strong>{{ $role->label() }}</strong>@if ($role->min_age !== null || $role->max_age !== null) ({{ $role->min_age ?? 0 }}–{{ $role->max_age ?? '99' }})@endif@if ($role->price_cents > 0): <span class="whitespace-nowrap">{{ \App\Models\Invoice::money($role->price_cents, $event->currency) }}</span>@endif
                @if ($event->status === 'open') · {{ $left === null || $left > 0 ? __('events.places_left', ['count' => $left ?? '∞']) : __('events.waitlist_only') }}@endif</li>
        @endforeach
    </ul>
    @if ($documents->isNotEmpty())
        <ul class="mt-4 space-y-1">@foreach ($documents as $d)<li><a class="underline" href="{{ route('event.document', $d) }}" @if (request()->boolean('embed')) target="_top" @endif>{{ $d->title }}</a></li>@endforeach</ul>
    @endif
    <div class="mt-6 grid gap-3">
        @if ($event->status === 'open')
            @if ($registerChild !== null)<a class="block rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 text-center font-semibold text-white" href="{{ $registerChild }}" target="_top">{{ __('public.register_child') }}</a>@endif
            @foreach ($forms as $f)<a class="block rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 text-center font-semibold text-white" href="{{ route('public.form', [$f->slug] + (request()->boolean('embed') ? ['embed' => 1] : [])) }}">{{ $f->titleText() }}</a>@endforeach
        @else
            @unless ($event->status === 'cancelled')<p role="status">{{ __($event->status === 'announced' ? 'public.not_open' : 'public.closed_event') }}@if ($event->status === 'announced' && $event->registration_opens_at) {{ $event->registration_opens_at->isoFormat('LLL') }}@endif</p>@endunless
        @endif
    </div>
    {{-- Each of the three details is shown when it is there, also a telephone number alone; the dot only between two of them. --}}
    @if ($event->contact_name || $event->contact_email || $event->contact_phone)<p class="mt-6 text-sm" data-contact>{{ __('admin.event.contact') }}: {{ $event->contact_name }}@if ($event->contact_email)@if ($event->contact_name) · @endif<a class="underline" href="mailto:{{ $event->contact_email }}">{{ $event->contact_email }}</a>@endif@if ($event->contact_phone)@if ($event->contact_name || $event->contact_email) · @endif{{ $event->contact_phone }}@endif</p>@endif
@endsection
