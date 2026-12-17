@extends('layouts.plain')
@section('title', __('portal.add_child'))
@section('content')
    <p class="mb-4 text-sm"><a class="underline" href="{{ route('portal') }}">← {{ __('portal.title') }}</a></p>
    <h1 class="mb-4 text-2xl font-semibold">{{ __('portal.add_child') }}</h1>
    @if ($errors->any())<div class="mb-4 rounded-lg notice-error p-3 text-sm" role="alert">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <form method="post" action="{{ route('portal.child.store') }}" class="space-y-4">
        @csrf
        {{-- N7 (204A): in the order and with the names of the page of the fields; date of birth and gender only when the portal shows them. --}}
        @foreach (\App\Support\People\CoreFields::ordered(['first_name', 'last_name', 'birth_date', 'gender']) as $core)
            @switch($core)
                @case('first_name')
                <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('first_name') }}</span>
                    <input name="first_name" required maxlength="120" value="{{ old('first_name') }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3"></label>
                    @break
                @case('last_name')
                <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('last_name') }}</span>
                    <input name="last_name" required maxlength="120" value="{{ old('last_name') }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3"></label>
                    @break
                @case('birth_date')
                @if (\App\Support\People\CoreFields::shownInPortal('birth_date'))
                        <div>
                            <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('birth_date') }}</span>
                                <input type="date" id="birth_date" name="birth_date" required value="{{ old('birth_date') }}" max="{{ \App\Support\LocalTime::today()->toDateString() }}" aria-describedby="birth_date-age" class="w-full rounded-lg border border-kasmin-field px-3 py-3"></label>
                            <x-age-today for="birth_date" :value="old('birth_date')" />
                        </div>
                @endif
                    @break
                @case('gender')
                @if (\App\Support\People\CoreFields::shownInPortal('gender'))
                        <div>
                            <label class="block"><span class="mb-1 block text-sm font-medium">{{ \App\Support\People\CoreFields::label('gender') }}</span>
                                {{-- The note of the chosen gender (setting, PE09) appears below; without JavaScript the one of the last choice. --}}
                                <select name="gender" required class="w-full rounded-lg border border-kasmin-field bg-white px-3 py-3"
                                    onchange="document.querySelectorAll('[data-gender-note]').forEach((n) => { n.hidden = n.dataset.genderNote !== this.value })">
                                    <option value="" disabled @selected(old('gender') === null)>{{ __('portal.please_choose') }}</option>
                                    @foreach (['female', 'male', 'diverse'] as $key)<option value="{{ $key }}" @selected(old('gender') === $key)>{{ __('admin.genders.'.$key) }}</option>@endforeach
                                </select></label>
                            @foreach ($genderNotes as $key => $note)
                                <p data-gender-note="{{ $key }}" @if (old('gender') !== $key) hidden @endif class="mt-2 rounded-lg bg-kasmin-page p-3 text-sm" role="note">{!! nl2br(e($note)) !!}</p>
                            @endforeach
                        </div>
                @endif
                    @break
            @endswitch
        @endforeach
        <p class="text-sm text-kasmin-muted">{{ __('portal.child_address_hint') }}</p>
        <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('portal.save') }}</button>
    </form>
@endsection
