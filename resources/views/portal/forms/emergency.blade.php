@extends('layouts.plain')
@section('title', __('forms.emergency_contacts'))
@section('content')
    <p class="mb-4 text-sm"><a class="underline" href="{{ route('portal') }}">← {{ __('portal.title') }}</a></p>
    <h1 class="mb-2 text-2xl font-semibold">{{ __('forms.emergency_contacts') }}</h1>
    <p class="mb-6 text-kasmin-700">{{ __(\App\Support\People\Children::used() && $person->wards()->exists() ? 'forms.emergency_person_intro' : 'forms.emergency_own_intro') }}</p>
    <form method="post" action="{{ route('portal.emergency.save') }}" class="space-y-4">
        @csrf
        @foreach ($orders as $childId => $order)
            <fieldset class="space-y-2 rounded-xl border border-kasmin-100 p-4" data-emergency-order>
                <legend class="text-sm font-medium">{{ __('forms.order_of', ['name' => $order['child']->first_name]) }}</legend>
                @foreach ($order['guardians'] as $i => $guardian)
                    <label class="flex items-center gap-3"><select name="order[{{ $childId }}][{{ $guardian->public_id }}]" class="rounded-lg border border-kasmin-200 px-3 py-2">@for ($n = 1; $n <= count($order['guardians']); $n++)<option value="{{ $n }}" @selected($n === $i + 1)>{{ $n }}.</option>@endfor</select> {{ $guardian->fullName() }}</label>
                @endforeach
            </fieldset>
        @endforeach
        @php($rows = $contacts->values())
        @for ($i = 0; $i < min(\App\Support\People\EmergencyContacts::MAX, max($rows->count() + 1, 2)); $i++)
            <fieldset class="grid gap-2 rounded-xl border border-kasmin-100 p-4 sm:grid-cols-3">
                <legend class="text-sm font-medium">{{ __('forms.contact_n', ['n' => $i + 1]) }}</legend>
                <input name="contacts[{{ $i }}][name]" value="{{ old('contacts.'.$i.'.name', $rows[$i]->name ?? '') }}" maxlength="120" placeholder="{{ __('forms.contact_name') }}" aria-label="{{ __('forms.contact_name') }}" class="rounded-lg border border-kasmin-200 px-3 py-2">
                <input name="contacts[{{ $i }}][relation]" value="{{ old('contacts.'.$i.'.relation', $rows[$i]->relation ?? '') }}" maxlength="60" placeholder="{{ __('forms.contact_relation') }}" aria-label="{{ __('forms.contact_relation') }}" class="rounded-lg border border-kasmin-200 px-3 py-2">
                <input name="contacts[{{ $i }}][phone]" value="{{ old('contacts.'.$i.'.phone', $rows[$i]->phone ?? '') }}" maxlength="40" type="tel" placeholder="{{ __('forms.contact_phone') }}" aria-label="{{ __('forms.contact_phone') }}" class="rounded-lg border border-kasmin-200 px-3 py-2">
                {{-- The note is kept when the contacts are saved again (the administration may have written one). --}}
                <input name="contacts[{{ $i }}][note]" value="{{ old('contacts.'.$i.'.note', $rows[$i]->note ?? '') }}" maxlength="250" placeholder="{{ __('forms.contact_note') }}" aria-label="{{ __('forms.contact_note') }}" class="rounded-lg border border-kasmin-200 px-3 py-2 sm:col-span-3">
                @foreach (['name', 'phone', 'note'] as $part)
                    @error('contacts.'.$i.'.'.$part)<p class="text-sm text-red-700 sm:col-span-3">{{ $message }}</p>@enderror
                @endforeach
            </fieldset>
        @endfor
        <button class="w-full rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white">{{ __('portal.save') }}</button>
    </form>
@endsection
