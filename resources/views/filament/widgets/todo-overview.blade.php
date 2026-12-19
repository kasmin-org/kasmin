@php
    $money = fn (int $c) => \App\Models\Invoice::money($c);
    $grid = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:1rem';
    // G19: every row is named like the menu entry it opens; the undeliverable mails open the mail log filtered (B4).
    $links = [
        'approvals' => \App\Filament\Resources\AutomationRuns\AutomationRunResource::getUrl('index'),
        'held_mails' => \App\Filament\Resources\HeldMails\HeldMailResource::getUrl('index'),
        'requests' => \App\Filament\Resources\Events\EventResource::getUrl('index'),
        'submissions' => \App\Filament\Resources\PublicSubmissions\PublicSubmissionResource::getUrl('index'),
        'duplicates' => \App\Filament\Pages\DuplicatesPage::getUrl(),
        'bad_addresses' => \App\Filament\Resources\BadAddresses\BadAddressResource::getUrl('index'),
        'deletion_requests' => \App\Filament\Pages\PrivacyPage::getUrl(),
        'bounced' => \App\Filament\Resources\OutgoingMails\OutgoingMailResource::getUrl('index', ['filters' => ['undeliverable' => ['isActive' => true]]]),
        'unmatched_payments' => \App\Filament\Resources\Payments\PaymentResource::getUrl('index'),
    ];
    // No links to pages the role may not open.
    $open = [
        'approvals' => \App\Filament\Resources\AutomationRuns\AutomationRunResource::canAccess(),
        'held_mails' => \App\Filament\Resources\HeldMails\HeldMailResource::canAccess(),
        'requests' => \App\Filament\Resources\Events\EventResource::canAccess(),
        'submissions' => \App\Filament\Resources\PublicSubmissions\PublicSubmissionResource::canAccess(),
        'duplicates' => \App\Filament\Pages\DuplicatesPage::canAccess(),
        'bad_addresses' => \App\Filament\Resources\BadAddresses\BadAddressResource::canAccess(),
        'deletion_requests' => \App\Filament\Pages\PrivacyPage::canAccess(),
        'bounced' => \App\Filament\Resources\OutgoingMails\OutgoingMailResource::canAccess(),
        'unmatched_payments' => \App\Filament\Resources\Payments\PaymentResource::canAccess(),
    ];
    // G25: only what is to do – rows with a number above 0; the registrations of the last 7 days are no task (the tiles of the
    // events show them). Warnings (bus overbooked, registration closing soon) come first.
    $tasks = collect($todos)->except('new_registrations')->reject(fn ($count, $key) => $key === 'unmatched_payments' && $finance === null)->filter(fn ($count) => $count > 0);
    // The warnings name only events the person may open (TodoOverview): each leads to the registrations of its event (G26).
    $eventUrl = fn (int $id) => \App\Filament\Resources\Events\EventResource::getUrl('registrations', ['record' => $id]);
    // Who is still missing leads to the list with the names, for who may see it.
    $mayList = fn (int $id) => \App\Support\Lists\EventLists::mayView(auth()->user(), 'missing', $id);
@endphp
<x-filament-widgets::widget>
    <div style="{{ $grid }}">
        <x-filament::section :heading="__('dashboard.todos')" data-todos>
            <ul class="text-sm">
                @foreach ($warnings as $w)
                    <li style="display:flex;gap:.5rem;padding:.15rem 0;color:var(--kasmin-bad)" class="font-medium" data-warning>
                        <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-5 w-5 shrink-0" />
                        <a href="{{ $eventUrl($w['event']) }}" class="underline">{{ $w['text'] }}</a>
                    </li>
                @endforeach
                @foreach ($tasks as $key => $count)
                    <li style="display:flex;justify-content:space-between;gap:.5rem;padding:.15rem 0" data-todo="{{ $key }}">
                        @if ($open[$key])<a href="{{ $links[$key] }}" class="underline">{{ __('dashboard.todo.'.$key) }}</a>@else<span>{{ __('dashboard.todo.'.$key) }}</span>@endif
                        <span class="font-semibold" style="color:var(--kasmin-warn)">{{ $count }}</span>
                    </li>
                @endforeach
                @if ($warnings === [] && $tasks->isEmpty())
                    <li class="text-gray-600 dark:text-gray-300" data-all-done>{{ __('dashboard.all_done') }}</li>
                @else
                    <li class="mt-1 text-gray-500 dark:text-gray-400">{{ __('dashboard.rest_done') }}</li>
                @endif
            </ul>
        </x-filament::section>
        @if ($finance !== null)
            <x-filament::section :heading="__('dashboard.finance')">
                <ul class="text-sm">
                    <li>{{ __('dashboard.open') }}: {{ $finance['open']['count'] }} ({{ $money($finance['open']['cents']) }})</li>
                    <li style="color:var(--kasmin-bad)">{{ __('dashboard.overdue') }}: {{ $finance['overdue']['count'] }} ({{ $money($finance['overdue']['cents']) }})</li>
                    <li>{{ __('dashboard.todo.unmatched_payments') }}: {{ $finance['unmatched'] }}</li>
                    <li>{{ __('dashboard.last_import') }}: {{ $finance['last_import'] ? \Illuminate\Support\Carbon::parse($finance['last_import'])->diffForHumans() : '–' }}</li>
                </ul>
            </x-filament::section>
        @endif
        {{-- G15: a tile without content is left out. --}}
        @if ($safety !== [])
            <x-filament::section :heading="__('dashboard.forms')">
                <ul class="text-sm">
                    @php($oneForm = collect($safety)->pluck('form')->unique()->count() <= 1)
                    @foreach ($safety as $s)
                        <li>{{ $s['event'] }}@unless ($oneForm) · {{ $s['form'] }}@endunless: <span style="color:var(--kasmin-good)">{{ $s['confirmed'] }} {{ __('dashboard.confirmed') }}</span>, @if ($s['missing'] > 0 && $mayList($s['id']))<a href="{{ \App\Filament\Resources\Events\EventResource::getUrl('lists', ['record' => $s['id'], 'list' => 'missing']) }}" class="underline" style="color:var(--kasmin-warn)">{{ $s['missing'] }} {{ __('dashboard.missing') }}</a>@else<span @if ($s['missing'] > 0) style="color:var(--kasmin-warn)" @endif>{{ $s['missing'] }} {{ __('dashboard.missing') }}</span>@endif@if ($s['changed'] > 0), {{ $s['changed'] }} {{ __('dashboard.changed') }}@endif</li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif
        <x-filament::section :heading="__('dashboard.automations')">
            <ul class="text-sm">
                @forelse ($automations['upcoming'] as $u)
                    <li>{{ $u['at']->isoFormat('dd L LT') }} – {{ $u['name'] }}@if ($u['event']) ({{ $u['event'] }})@endif</li>
                @empty
                    <li class="text-gray-500">{{ __('dashboard.no_automations') }}</li>
                @endforelse
                @if ($automations['failed'] > 0)
                    <li style="color:var(--kasmin-bad)">{{ trans_choice('dashboard.failed_runs', $automations['failed'], ['count' => $automations['failed']]) }}</li>
                @endif
            </ul>
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
