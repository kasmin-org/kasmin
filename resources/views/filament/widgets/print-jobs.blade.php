<x-filament-widgets::widget>
    <div @if ($polling) wire:poll.{{ $seconds }}s="tick" @endif>
        @if ($jobs->isNotEmpty())
            <x-filament::section :heading="__('letters.jobs.heading')" compact>
                <ul class="text-sm" style="display:grid;gap:.5rem">
                    @foreach ($jobs as $job)
                        @php($data = \App\Support\Mail\PrintJobs::data($job))
                        <li wire:key="print-job-{{ $job->id }}" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;overflow-wrap:anywhere">
                            <span>
                                <strong>{{ __('letters.jobs.kinds.'.$job->kind, ['count' => $data['selected']]) }}</strong> ·
                                @if ($job->status === 'running')
                                    <span role="status">{{ __('letters.jobs.running', ['block' => $data['block'], 'blocks' => $job->blocks]) }}</span>
                                @elseif ($job->status === 'done')
                                    {{ __('letters.jobs.done', ['count' => $data['letters'], 'until' => $job->expires_at?->isoFormat('L LT')]) }}
                                    @if ($data['without_address'] > 0)<span style="opacity:.75">({{ trans_choice('letters.without_address', $data['without_address'], ['count' => $data['without_address']]) }})</span>@endif
                                @elseif ($job->status === 'expired')
                                    {{ __('letters.jobs.expired') }}
                                @else
                                    <span style="color:#b91c1c">{{ __('letters.jobs.failed') }} {{ $job->error }}</span>
                                @endif
                            </span>
                            @if ($job->status === 'running')
                                <x-filament::loading-indicator class="h-5 w-5" />
                            @elseif ($job->status === 'done' && $job->expires_at?->isFuture())
                                <x-filament::button tag="a" size="sm" icon="heroicon-o-arrow-down-tray" :href="route('admin.print-jobs.download', $job)">{{ __('letters.jobs.download') }}</x-filament::button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif
    </div>
</x-filament-widgets::widget>
