@extends('layouts.plain')
@section('title', __('forms.emergency_contacts'))
@section('content')
    <p class="mb-4 text-sm"><a class="underline" href="{{ route('portal') }}">← {{ __('portal.title') }}</a></p>
    <h1 class="mb-2 text-2xl font-semibold">{{ __('forms.emergency_contacts') }}</h1>
    <p class="mb-6 text-kasmin-muted">{{ __($children->isNotEmpty() ? 'forms.emergency_person_intro' : 'forms.emergency_own_intro') }}</p>
    <form method="post" action="{{ route('portal.emergency.save') }}" class="space-y-6">
        @csrf
        @if ($children->isNotEmpty())<h2 class="text-lg font-semibold">{{ __('forms.emergency_for_all') }}</h2>@endif
        @include('portal.forms.emergency-rows', ['base' => 'contacts', 'rows' => $contacts->values()])
        {{-- Contacts of one child only, e.g. the other legal guardian (P38: an emergency contact of the child, without access). --}}
        @foreach ($children as $child)
            <h2 class="text-lg font-semibold">{{ __('forms.emergency_for_child', ['name' => $child->first_name]) }}</h2>
            <p class="text-sm text-kasmin-muted">{{ __('forms.emergency_child_hint') }}</p>
            @include('portal.forms.emergency-rows', ['base' => 'children.'.$child->public_id, 'rows' => $child->emergencyContacts->sortBy('sort')->values()])
        @endforeach
        <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('portal.save') }}</button>
    </form>
@endsection
