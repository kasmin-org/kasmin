@php
    $money = fn (int $c) => \App\Models\Invoice::money($c);
    $grid = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:1rem';
    // G19: every row is named like the menu entry it opens; the undeliverable mails open the mail log filtered (B4).
    $links = [
        'approvals' => \App\Filament\Resources\AutomationRuns\AutomationRunResource::getUrl('index'),
        'requests' => \App\Filament\Resources\Events\EventResource::getUrl('index'),
        'new_registrations' => \App\Filament\Resources\Events\EventResource::getUrl('index'),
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
        'requests' => \App\Filament\Resources\Events\EventResource::canAccess(),
        'new_registrations' => \App\Filament\Resources\Events\EventResource::canAccess(),
        'submissions' => \App\Filament\Resources\PublicSubmissions\PublicSubmissionResource::canAccess(),
        'duplicates' => \App\Filament\Pages\DuplicatesPage::canAccess(),
        'bad_addresses' => \App\Filament\Resources\BadAddresses\BadAddressResource::canAccess(),
        'deletion_requests' => \App\Filament\Pages\PrivacyPage::canAccess(),
        'bounced' => \App\Filament\Resources\OutgoingMails\OutgoingMailResource::canAccess(),
        'unmatched_payments' => \App\Filament\Resources\Payments\PaymentResource::canAccess(),
    ];
@endphp
<x-filament-widgets::widget>
    <div style="{{ $grid }}">
        <x-filament::section :heading="__('dashboard.todos')">
            <ul class="text-sm">
                @foreach ($todos as $key => $count)
                    @continue($key === 'unmatched_payments' && $finance === null)
                    <li style="display:flex;justify-content:space-between;gap:.5rem;padding:.15rem 0">
                        @if ($open[$key])<a href="{{ $links[$key] }}" class="underline">{{ __('dashboard.todo.'.$key) }}</a>@else<span>{{ __('dashboard.todo.'.$key) }}</span>@endif
                        <span class="font-semibold" @if ($count > 0 && $key !== 'new_registrations') style="color:#b45309" @endif>{{ $count }}</span>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
        @if ($finance !== null)
            <x-filament::section :heading="__('dashboard.finance')">
                <ul class="text-sm">
                    <li>{{ __('dashboard.open') }}: {{ $finance['open']['count'] }} ({{ $money($finance['open']['cents']) }})</li>
                    <li style="color:#b91c1c">{{ __('dashboard.overdue') }}: {{ $finance['overdue']['count'] }} ({{ $money($finance['overdue']['cents']) }})</li>
                    <li>{{ __('dashboard.todo.unmatched_payments') }}: {{ $finance['unmatched'] }}</li>
                    <li>{{ __('dashboard.last_import') }}: {{ $finance['last_import'] ? \Illuminate\Support\Carbon::parse($finance['last_import'])->diffForHumans() : '–' }}</li>
                </ul>
            </x-filament::section>
        @endif
        <x-filament::section :heading="__('dashboard.forms')">
            <ul class="text-sm">
                @php($oneForm = collect($safety)->pluck('form')->unique()->count() <= 1)
                @forelse ($safety as $s)
                    <li>{{ $s['event'] }}@unless ($oneForm) · {{ $s['form'] }}@endunless: <span style="color:#15803d">{{ $s['confirmed'] }} {{ __('dashboard.confirmed') }}</span>, <span @if ($s['missing'] > 0) style="color:#b45309" @endif>{{ $s['missing'] }} {{ __('dashboard.missing') }}</span>@if ($s['changed'] > 0), {{ $s['changed'] }} {{ __('dashboard.changed') }}@endif</li>
                @empty
                    <li class="text-gray-500">–</li>
                @endforelse
            </ul>
        </x-filament::section>
        <x-filament::section :heading="__('dashboard.automations')">
            <ul class="text-sm">
                @forelse ($automations['upcoming'] as $u)
                    <li>{{ $u['at']->isoFormat('dd L LT') }} – {{ $u['name'] }}@if ($u['event']) ({{ $u['event'] }})@endif</li>
                @empty
                    <li class="text-gray-500">{{ __('dashboard.no_automations') }}</li>
                @endforelse
                @if ($automations['failed'] > 0)
                    <li style="color:#b91c1c">{{ trans_choice('dashboard.failed_runs', $automations['failed'], ['count' => $automations['failed']]) }}</li>
                @endif
            </ul>
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
