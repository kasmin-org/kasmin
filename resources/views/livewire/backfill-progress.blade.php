<div data-backfill @if ($status !== null && $status['pending']) wire:poll.{{ $seconds }}s="tick" @endif>
    @if ($status !== null && $status['pending'])
        @php($percent = $status['total'] > 0 ? (int) floor($status['done'] * 100 / $status['total']) : 0)
        <div role="status" data-backfill-running style="margin:1rem;padding:.75rem 1rem;border-radius:.5rem;background:#fff2b3;color:#222">
            <strong>{{ __('accounting.backfill.running', ['done' => $status['done'], 'total' => $status['total']]) }}</strong>
            <div role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" style="margin:.5rem 0;height:.75rem;max-width:32rem;border-radius:.5rem;background:rgba(0,0,0,.15);overflow:hidden">
                <div style="height:100%;width:{{ $percent }}%;background:#187f22;transition:width .3s"></div>
            </div>
            {{ __('accounting.backfill.running_hint') }}
        </div>
    @elseif ($status !== null && $watched && $status['failed'] === 0)
        <div role="status" data-backfill-done style="margin:1rem;padding:.75rem 1rem;border-radius:.5rem;background:#d9f2dc;color:#14501c">
            <strong>{{ __('accounting.backfill.done') }}</strong> {{ trans_choice('accounting.periods.booked', $status['made'], ['count' => $status['made']]) }}
            <a href="" style="text-decoration:underline;font-weight:600">{{ __('accounting.backfill.reload') }}</a>
        </div>
    @endif
    @if ($status !== null && ! $status['pending'] && $status['failed'] > 0 && ($watched || $details))
        {{-- What the last run could not book, with the names: only here, never in a notification or its mail. --}}
        <div role="alert" data-backfill-failed style="margin:1rem;padding:.75rem 1rem;border-radius:.5rem;background:#fde2e2;color:#8a1c1c;overflow-wrap:anywhere">
            <strong>{{ trans_choice('accounting.backfill.failed', $status['failed'], ['count' => $status['failed']]) }}</strong>
            <ul style="margin:.25rem 0 .25rem 1.25rem;list-style:disc">
                @foreach ($status['failures'] as $failure)<li>{{ $failure }}</li>@endforeach
                @if ($status['failed'] > count($status['failures']))<li>{{ __('accounting.backfill.more', ['count' => $status['failed'] - count($status['failures'])]) }}</li>@endif
            </ul>
            {{ __('accounting.backfill.failed_hint') }}
        </div>
    @endif
</div>
