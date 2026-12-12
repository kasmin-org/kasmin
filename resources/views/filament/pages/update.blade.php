<x-filament-panels::page>
    <x-filament::section :heading="__('system.update.title')">
        @if ($docker)
            <p class="rounded-lg p-3 text-sm" style="background:#fdf0d5;color:#7a4b00">{{ __('system.update.docker') }}</p>
        @else
            @livewire(\App\Livewire\SystemUpdate::class)
        @endif
    </x-filament::section>

    {{-- N7 (238): every update with its report, kept for good; only administrators see this page. --}}
    <x-filament::section :heading="__('system.update_history.title')" :description="__('system.update_history.intro')" data-update-history>
        @if ($history->isEmpty())
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('system.update_history.empty') }}</p>
        @else
            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($history as $run)
                    <li class="py-3" data-update-run="{{ $run->id }}">
                        <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 text-sm">
                            <span class="font-medium"><time datetime="{{ $run->finished_at->toIso8601String() }}">{{ \App\Support\LocalTime::local($run->finished_at)?->isoFormat('LLL') }}</time></span>
                            <span>{{ __('system.update_history.from_to', ['from' => $run->from_version ?? __('system.update_history.unknown'), 'to' => $run->to_version]) }}</span>
                            <span class="text-gray-600 dark:text-gray-400">{{ __('system.update_history.kinds.'.$run->kind) }}</span>
                            <x-filament::badge :color="$run->status === 'done' ? 'success' : 'danger'">{{ __('system.update_history.statuses.'.$run->status) }}</x-filament::badge>
                        </div>
                        <details class="mt-2 text-sm">
                            <summary class="cursor-pointer text-primary-600 dark:text-primary-400">{{ __('system.update_history.show_report') }}</summary>
                            <div class="mt-2 space-y-2">
                                @if ($run->started_at)<p class="text-gray-600 dark:text-gray-400">{{ __('system.update_history.started', ['time' => \App\Support\LocalTime::local($run->started_at)?->isoFormat('LLL')]) }}</p>@endif
                                @if (($run->report ?? []) === [])
                                    <p>{{ __('system.update_history.no_report') }}</p>
                                @else
                                    <ul class="list-disc ps-5">@foreach ($run->report as $line)<li>{{ $line }}</li>@endforeach</ul>
                                @endif
                                @php($changes = \App\Support\System\UpdateHistory::changes($run))
                                @if ($changes !== '')
                                    <p class="font-medium">{{ __('system.update_history.changes') }}</p>
                                    <div class="prose prose-sm max-w-none dark:prose-invert">{!! $changes !!}</div>
                                @endif
                            </div>
                        </details>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-panels::page>
