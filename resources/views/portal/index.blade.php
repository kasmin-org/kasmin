@extends('layouts.plain')
@section('title', __('portal.title'))
@section('content')
    <div class="mb-4 flex items-center justify-between gap-2">
        <h1 class="text-2xl font-semibold">{{ __('portal.hello', ['name' => $person?->fullName() ?? '']) }}</h1>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="min-h-11 text-sm underline">{{ __('portal.logout') }}</button></form>
    </div>
    @if (session('status'))<div class="mb-4 rounded-lg notice-success p-3 text-sm" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mb-4 rounded-lg notice-error p-3 text-sm" role="alert">{{ $errors->first() }}</div>@endif
    {{-- G27: "Please do" at the top – every missing form and open invoice of the person and each child, most urgent first. --}}
    @if ($tasks !== [])
        <section class="mb-6 rounded-xl bg-summer-500/15 p-4" aria-labelledby="tasks" data-tasks>
            <h2 id="tasks" class="mb-2 text-lg font-semibold">{{ __('portal.tasks') }}</h2>
            <ul class="text-sm">@foreach ($tasks as $task)<li><a class="flex min-h-11 items-center underline @if ($task['urgent']) font-semibold @endif" href="{{ $task['url'] }}">{{ $task['text'] }}</a></li>@endforeach</ul>
        </section>
    @endif
    @if ($teamEvents->isNotEmpty())
        <section class="mb-6" aria-labelledby="team">
            <h2 id="team" class="mb-2 text-lg font-semibold">{{ __('portal.team') }}</h2>
            <ul class="space-y-1 text-sm">@foreach ($teamEvents as $e)<li><a class="underline" href="{{ route('portal.team', $e->public_id) }}">{{ $e->title }}</a> · {{ $e->starts_at->isoFormat('LL') }}</li>@endforeach</ul>
        </section>
    @endif
    @if ($children->isNotEmpty())
        <section class="mb-6" aria-labelledby="children">
            <h2 id="children" class="mb-3 text-lg font-semibold">{{ __('portal.children') }}</h2>
            <div class="grid gap-3">
                @foreach ($children as $child)
                    {{-- G27: the card looks like what it is – a link to the page of the child ("Details →"), with its missing forms. --}}
                    <a href="{{ route('portal.child', $child->public_id) }}" class="block rounded-xl border border-kasmin-field p-4 hover:border-kasmin-600" data-child>
                        <div class="flex items-baseline justify-between gap-2">
                            <h3 class="font-semibold">{{ $child->fullName() }}</h3>
                            <span class="shrink-0 text-sm font-medium text-kasmin-link underline" aria-hidden="true">{{ __('portal.details') }} →</span>
                        </div>
                        @if ($child->birth_date && \App\Support\People\CoreFields::shownInPortal('birth_date'))
                            <p class="text-sm text-kasmin-muted">{{ __('portal.age', ['age' => $child->ageAt()]) }}</p>
                        @endif
                        @if (in_array($sheets[$child->id] ?? null, ['missing', 'expired', 'confirmed'], true))<p class="mt-1 text-sm">{{ __('portal.sheet') }}: <strong>{{ __('forms.status.'.$sheets[$child->id]) }}</strong></p>@endif
                        @foreach ($childForms[$child->id] ?? [] as $missing)<p class="mt-1 text-sm" data-child-form>{{ $missing['label'] }}: <strong>{{ $missing['status'] }}</strong></p>@endforeach
                        @foreach ($child->participations()->with('event')->whereNotIn('status', ['cancelled', 'declined'])->get()->filter(fn ($p) => $p->visibleInPortal($person)) as $p)
                            <p class="mt-1 text-sm">{{ $p->event->title }}: <strong>{{ __('events.status.'.$p->status) }}</strong>@if ($p->status === 'waitlist') ({{ __('events.waitlist_position', ['position' => $p->waitlistPosition(), 'total' => $p->event->roles()->where('role_key', $p->role_key)->first()?->waitlistLength()]) }})@endif</p>
                        @endforeach
                    </a>
                @endforeach
            </div>
            <a href="{{ route('portal.emergency') }}" class="mt-3 inline-flex min-h-11 items-center text-sm underline">{{ __('forms.emergency_contacts') }}</a>
        </section>
    @elseif (auth()->user()?->isAdministrative())
        <p class="mb-2">{{ __('portal.no_family_admin') }}</p>
        <a href="/admin" class="mb-4 block w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 text-center font-semibold text-white">{{ __('portal.to_admin') }}</a>
    @endif
    {{-- G27: with children, the own registrations of the adult are named so and shown only when there are some or some are open; G33: 44 px high. --}}
    @if ($person)<p class="mb-4 flex flex-wrap gap-x-6"><a class="inline-flex min-h-11 items-center underline" href="{{ route('portal.profile') }}">{{ __('portal.profile') }}</a>@if ($ownRegistrations)<a class="inline-flex min-h-11 items-center underline" href="{{ route('portal.child', $person->public_id) }}" data-own-registrations>{{ __($children->isEmpty() ? 'public.own' : 'portal.own_adult') }}</a>@endif @if ($children->isEmpty() && \App\Support\People\EmergencyContacts::offered($person))<a class="inline-flex min-h-11 items-center underline" href="{{ route('portal.emergency') }}">{{ __('forms.emergency_contacts') }}</a>@endif@if ($expenses)<a class="inline-flex min-h-11 items-center underline" href="{{ route('portal.expenses') }}" data-expenses-link>{{ __('accounting.expenses.portal.title') }}</a>@endif</p>@endif
    @if (\App\Support\People\SignUps::mayAddChildren($person))
        <a href="{{ route('portal.child.create') }}" class="mt-2 block w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 text-center font-semibold text-white">{{ __('portal.add_child') }}</a>
    @endif
    @if ($memberships->isNotEmpty())
        <section class="mb-6" data-memberships>
            <h2 class="mb-2 text-lg font-semibold">{{ __('portal.memberships') }}</h2>
            <ul class="divide-y divide-kasmin-line text-sm">
                @foreach ($memberships as $membership)
                    <li class="py-2">{{ $membership->type?->label() ?? '–' }} · {{ __('portal.membership_since', ['date' => $membership->starts_on?->isoFormat('LL')]) }}@if ($membership->ends_on) · {{ __('portal.membership_until', ['date' => $membership->ends_on->isoFormat('LL')]) }}@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($invoices->isNotEmpty())
        <section class="mt-8" id="invoices">
            <h2 class="mb-2 text-lg font-semibold">{{ __('finance.invoices') }}</h2>
            <ul class="divide-y divide-kasmin-line text-sm">
                @foreach ($invoices as $invoice)
                    @php($state = $invoice->isOverdue() ? 'overdue' : $invoice->status)
                    {{-- G38: the link says that it opens a PDF; G33: it covers the whole row (the payment data stay above it). --}}
                    <li class="relative flex min-h-11 flex-wrap items-baseline justify-between gap-2 py-2">
                        <span>
                            <a class="underline after:absolute after:inset-0 after:content-['']" href="{{ route('portal.invoice.pdf', $invoice) }}" target="_blank" rel="noopener" data-invoice-pdf>{{ __('finance.type.'.$invoice->type) }} {{ $invoice->number }} (PDF)</a>
                            @if ($invoice->event)<span class="text-kasmin-muted">· {{ $invoice->event->title }}</span>@endif
                        </span>
                        <span class="text-right">
                            {{ \App\Models\Invoice::money(in_array($invoice->status, ['issued', 'partially_paid'], true) ? $invoice->openCents() : $invoice->total_cents, $invoice->currency) }}
                            <span @class(['ml-1 rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-green-100 text-green-900' => $state === 'paid', 'bg-red-100 text-red-900' => $state === 'overdue', 'bg-amber-100 text-amber-900' => in_array($state, ['issued', 'partially_paid'], true), 'bg-gray-100 text-gray-700' => in_array($state, ['cancelled', 'corrected'], true)])>{{ __('finance.status.'.$state) }}</span>
                            @if (in_array($invoice->status, ['issued', 'partially_paid'], true) && $invoice->due_on)
                                <span class="block text-xs text-kasmin-muted">{{ __('finance.due_on') }} {{ $invoice->due_on->isoFormat('LL') }} · {{ __('finance.reference') }} {{ \App\Support\Documents\SwissQr::paymentReference($invoice) }}</span>
                                @if ($pay['iban'] !== '')<details class="relative z-10 mt-1 text-left text-xs"><summary class="cursor-pointer underline">{{ __('portal.pay') }}</summary>
                                    <p>{{ $pay['name'] }}<br>IBAN {{ trim(chunk_split($pay['iban'], 4, ' ')) }}@if ($pay['bic'])<br>BIC {{ $pay['bic'] }}@endif<br>{{ __('finance.amount') }} {{ \App\Models\Invoice::money($invoice->openCents(), $invoice->currency) }}<br>{{ __('finance.reference') }} {{ \App\Support\Documents\SwissQr::paymentReference($invoice) }}</p>
                                    @if ($qr = app(\App\Support\Finance\InvoicePdf::class)->qrCode($invoice))<img src="{{ $qr }}" alt="{{ __('finance.qr_hint') }}" class="mt-2 h-40 w-40">@endif</details>@endif
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($mails->isNotEmpty())
        <section class="mt-8">
            <h2 class="mb-2 text-lg font-semibold">{{ __('portal.mails') }}</h2>
            <ul class="divide-y divide-kasmin-line text-sm">
                @foreach ($mails as $mail)
                    <li class="py-2"><a class="inline-flex min-h-11 items-center underline" href="{{ route('portal.mail', $mail->uuid) }}">{{ $mail->subject }}</a> <span class="text-kasmin-muted">· {{ $mail->created_at->isoFormat('LLL') }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
