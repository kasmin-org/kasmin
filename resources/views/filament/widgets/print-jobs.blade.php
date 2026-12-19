<x-filament-widgets::widget>
    <div @if ($polling) wire:poll.{{ $seconds }}s="tick" @endif>
        @if ($jobs->isNotEmpty())
            <x-filament::section :heading="__('letters.jobs.heading')" compact>
                <ul class="text-sm" style="display:grid;gap:.5rem">
                    @foreach ($jobs as $job)
                        @php($data = \App\Support\Mail\PrintJobs::data($job, $waiting[$job->id] ?? false))
                        <li wire:key="print-job-{{ $job->id }}" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;overflow-wrap:anywhere">
                            <span>
                                <strong>{{ __('letters.jobs.kinds.'.$job->kind, ['count' => $data['selected']]) }}</strong> ·
                                @if ($job->status === 'running')
                                    <span role="status">{{ __('letters.jobs.running', ['block' => $data['block'], 'blocks' => $job->blocks]) }}</span>
                                @elseif ($data['file_available'])
                                    {{ __('letters.jobs.done', ['count' => $data['letters'], 'until' => $job->expires_at?->isoFormat('L LT')]) }}
                                    @if ($data['without_address'] > 0)<span style="opacity:.75">({{ trans_choice('letters.without_address', $data['without_address'], ['count' => $data['without_address']]) }})</span>@endif
                                    @if ($data['marked_at'] !== null)<span style="opacity:.75">{{ __('letters.jobs.marked_at', ['at' => \App\Support\LocalTime::fromDatabase($data['marked_at'])?->isoFormat('L LT')]) }}</span>@endif
                                @elseif ($data['awaits_marking'])
                                    {{-- 0.47.1 (13B): the file is gone, the letters printed from it can still be marked --}}
                                    {{ __('letters.jobs.expired_mark', ['count' => $data['letters']]) }}
                                @elseif (in_array($job->status, ['done', 'expired'], true))
                                    {{ __('letters.jobs.expired') }}
                                @else
                                    <span style="color:var(--kasmin-bad)">{{ __('letters.jobs.failed') }} {{ $job->error }}</span>
                                @endif
                            </span>
                            @if ($job->status === 'running')
                                <x-filament::loading-indicator class="h-5 w-5" />
                            @elseif ($data['file_available'] || $data['awaits_marking'])
                                <span style="display:flex;flex-wrap:wrap;gap:.5rem">
                                    @if ($data['file_available'])
                                        <x-filament::button tag="a" size="sm" icon="heroicon-o-arrow-down-tray" :href="route('admin.print-jobs.download', $job)">{{ __('letters.jobs.download') }}</x-filament::button>
                                    @endif
                                    {{-- 0.46.1: marking is a POST of the page (with its token), never the download link --}}
                                    @if ($job->kind === 'letters' && $mayMark && $data['marked_at'] === null)
                                        <x-filament::button size="sm" color="gray" icon="heroicon-o-check" wire:click="markPrinted({{ $job->id }})"
                                            wire:confirm="{{ __('letters.jobs.mark_confirm', ['count' => $data['letters']]) }}" wire:key="mark-{{ $job->id }}">{{ __('letters.mark') }}</x-filament::button>
                                    @endif
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif
    </div>
</x-filament-widgets::widget>
