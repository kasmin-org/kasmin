<div data-event-folder-job @if ($data !== null && $data['status'] === 'running') wire:poll.{{ $seconds }}s="tick" @endif style="margin-bottom:1rem">
    @if ($allowed)
        <div class="text-sm" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;overflow-wrap:anywhere">
            <span>
                <strong>{{ __('lists.folder') }}</strong> ·
                @if ($data === null)
                    <span data-event-folder-hint>{{ __('lists.folder_jobs.hint', ['max' => $max]) }}</span>
                @elseif ($data['status'] === 'running')
                    <span role="status">{{ __('lists.folder_jobs.running', ['block' => $data['block'], 'blocks' => $data['blocks']]) }}</span>
                @elseif ($data['file_available'])
                    {{ __('lists.folder_jobs.done', ['count' => $data['children'], 'people' => $data['people'], 'until' => $job->expires_at?->isoFormat('L LT')]) }}
                    @if ($data['without_health_form'] > 0)<span style="opacity:.75">{{ trans_choice('lists.folder_jobs.without_health_form', $data['without_health_form'], ['count' => $data['without_health_form']]) }}</span>@endif
                @elseif (in_array($data['status'], ['done', 'expired'], true))
                    {{ __('lists.folder_jobs.expired') }}
                @else
                    <span style="color:var(--kasmin-bad)">{{ __('lists.folder_jobs.failed') }} {{ $data['error'] }}</span>
                @endif
            </span>
            <span style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
                @if ($data !== null && $data['status'] === 'running')
                    <x-filament::loading-indicator class="h-5 w-5" />
                @else
                    @if ($data !== null && $data['file_available'])
                        <x-filament::button tag="a" size="sm" icon="heroicon-o-arrow-down-tray" :href="route('admin.lists.folder-job', $data['id'])">{{ __('lists.folder_jobs.download') }}</x-filament::button>
                    @endif
                    {{-- a POST of the page with its token, never a link; disabled while it is sent (double clicks: the job is unique per event) --}}
                    <x-filament::button size="sm" :color="$data !== null && $data['file_available'] ? 'gray' : 'warning'" icon="heroicon-o-folder" wire:click="start" wire:loading.attr="disabled" wire:target="start"
                        data-event-folder-start>{{ $data !== null && $data['file_available'] ? __('lists.folder_jobs.start_again') : __('lists.folder_jobs.start') }}</x-filament::button>
                @endif
            </span>
        </div>
    @endif
</div>
