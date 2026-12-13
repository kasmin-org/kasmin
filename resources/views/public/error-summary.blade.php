{{--
    G2: above a public form only a short note that fields are marked, plus the messages that belong to no field (the check
    against spam). Every other message stands at its field (public.field-error). Read out at once (role="alert"). The preview
    of the portal shows its own message (layouts.plain).
--}}
@php($own = collect($errors->getMessages())->only(['pow', 'website']))
@php($atFields = collect($errors->getMessages())->except(['pow', 'website', 'preview']))
@if ($own->isNotEmpty() || $atFields->isNotEmpty())
    <div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert" data-error-summary>
        @if ($atFields->isNotEmpty())<p class="font-semibold">{{ __('public.errors_summary') }}</p>@endif
        @foreach ($own->flatten() as $message)<p>{{ $message }}</p>@endforeach
    </div>
@endif
