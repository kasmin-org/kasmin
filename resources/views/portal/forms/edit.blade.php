@extends('layouts.plain')
@section('title', $form->label())
@section('content')
    <p class="mb-4 text-sm"><a class="underline" href="{{ route('portal.child', $child->public_id) }}">← {{ $child->fullName() }}</a></p>
    <h1 class="text-2xl font-semibold">{{ $form->label() }}</h1>
    <p class="mb-2 text-sm text-kasmin-muted">{{ $child->fullName() }} · {{ __('forms.status.'.$status) }}@if ($current?->confirmed_at) · {{ __('forms.confirmed_on', ['date' => $current->confirmed_at->isoFormat('LL')]) }}@endif</p>
    @if ($form->descriptionText())<p class="mb-4">{{ $form->descriptionText() }}</p>@endif
    {{-- Package 02c: no confirmation with one click; the form is prefilled and confirmed at the bottom after a look at everything. --}}
    <p class="mb-6 rounded-xl bg-summer-500/15 p-4 font-medium" data-form-intro>{{ __($current ? 'forms.prefilled_intro' : 'forms.fill_in_intro') }}</p>

    {{-- G2: the message stands at each question; from the top of a long form the way there. The first one gets the focus. --}}
    @if ($errors->any())
        <div class="mb-6 rounded-lg notice-error p-3 text-sm" role="alert" data-form-errors>
            <p>{{ __('forms.not_saved') }}</p>
            @foreach ($form->fields->filter(fn ($f) => $errors->has('values.'.$f->key) || $errors->has('values.'.$f->key.'.*')) as $wrong)
                <p><a class="inline-block py-1 underline" href="#q_{{ $wrong->key }}">{{ $wrong->labelText() }}</a></p>
            @endforeach
        </div>
    @endif
    <form method="post" action="{{ route('portal.form.update', [$child->public_id, $form->id]) }}" class="space-y-4">
        @csrf
        @if ($contacts !== null)
            @include('portal.forms.contacts')
        @endif
        @foreach ($form->fields as $field)
            @include('portal.forms.field', ['field' => $field, 'values' => $values])
        @endforeach
        @include('portal.forms.summary', ['id' => 'save'])
        <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white" data-confirm-form>{{ __('forms.save_confirm') }}</button>
        <x-first-error />
    </form>

    @if ($history->isNotEmpty())
        <section class="mt-8">
            <h2 class="mb-2 font-semibold">{{ __('forms.history') }}</h2>
            <ul class="space-y-1 text-sm">
                @foreach ($history as $h)
                    <li>{{ $h->created_at->isoFormat('LLL') }} – {{ $h->changed_keys ? __('forms.changed', ['fields' => collect($h->changed_keys)->map(fn ($k) => $form->fields->firstWhere('key', $k)?->labelText() ?? $k)->implode(', ')]) : __('forms.unchanged') }}</li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
