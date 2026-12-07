{{-- Package 19b: the booking period people work in, at the top of the menu of the accounting; another one is chosen for the
     session from the list. A period in the past gets a warning, so nobody types this year's bookings into last year. --}}
@php($active = \App\Support\Accounting\ActivePeriod::get())
@php($today = \App\Models\Period::of(\App\Support\LocalTime::today()))
<div class="mb-4 px-2" data-active-period>
    @if ($active === null)
        <p class="rounded-lg bg-warning-50 p-2 text-sm text-warning-800 dark:bg-warning-400/10 dark:text-warning-300" data-period-none>
            {{ __('finance_nav.period.none') }}
            @if (\App\Filament\Resources\Periods\PeriodResource::canCreate())
                <a class="font-semibold underline" href="{{ \App\Filament\Resources\Periods\PeriodResource::getUrl('index', ['action' => 'create']) }}">{{ __('finance_nav.period.create') }}</a>
            @endif
        </p>
    @else
        @php($periods = \App\Models\Period::query()->latest('starts_on')->limit(30)->get())
        <x-filament::dropdown placement="bottom-start" width="xs">
            <x-slot name="trigger">
                {{-- The name read out starts with the visible text (WCAG 2.5.3): "Booking period 2027 – switch". --}}
                <button type="button" class="flex w-full items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-start hover:bg-gray-100 focus-visible:bg-gray-100 dark:hover:bg-white/5 dark:focus-visible:bg-white/5"
                        data-period-trigger>
                    <span>
                        <span class="block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('finance_nav.period.label') }}</span>
                        <span class="block text-sm font-semibold text-gray-950 dark:text-white" data-period-name>{{ $active->name }}</span>
                        <span class="sr-only">– {{ __('finance_nav.period.switch') }}</span>
                    </span>
                    {{ \Filament\Support\generate_icon_html('heroicon-m-chevron-down', size: \Filament\Support\Enums\IconSize::Small) }}
                </button>
            </x-slot>
            <x-filament::dropdown.list>
                @foreach ($periods as $period)
                    <x-filament::dropdown.list.item tag="form" method="post" :action="route('filament.admin.accounting.active-period', $period)"
                        :icon="$period->is($active) ? 'heroicon-m-check' : null" data-period-option="{{ $period->id }}">
                        {{ $period->name }}
                        @if ($today !== null && $period->is($today)) <span class="text-gray-500">· {{ __('finance_nav.period.current') }}</span>@endif
                        @if ($period->isClosed()) <span class="text-gray-500">· {{ __('finance_nav.period.closed') }}</span>@endif
                    </x-filament::dropdown.list.item>
                @endforeach
            </x-filament::dropdown.list>
        </x-filament::dropdown>
        @if (\App\Support\Accounting\ActivePeriod::inPast($active))
            <div class="mt-1 rounded-lg bg-warning-50 p-2 text-sm text-warning-800 dark:bg-warning-400/10 dark:text-warning-300" role="status" data-period-past>
                <p>{{ __('finance_nav.period.past', ['date' => $active->ends_on->isoFormat('L')]) }}</p>
                @if ($today !== null && ! $today->is($active))
                    <form method="post" action="{{ route('filament.admin.accounting.active-period', $today) }}" class="mt-1">
                        @csrf
                        <button type="submit" class="font-semibold underline">{{ __('finance_nav.period.back', ['name' => $today->name]) }}</button>
                    </form>
                @elseif ($today === null)
                    <p class="mt-1">{{ __('finance_nav.period.no_current') }}
                        @if (\App\Filament\Resources\Periods\PeriodResource::canCreate())
                            <a class="font-semibold underline" href="{{ \App\Filament\Resources\Periods\PeriodResource::getUrl('index', ['action' => 'create']) }}">{{ __('finance_nav.period.create') }}</a>
                        @endif
                    </p>
                @endif
            </div>
        @endif
    @endif
</div>
