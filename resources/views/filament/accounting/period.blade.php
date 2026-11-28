@php($money = fn (int $c) => \App\Support\Accounting\Money::format($c))
<div class="space-y-4 text-sm" data-period>
    <dl class="grid gap-x-4 gap-y-1" style="grid-template-columns:max-content 1fr">
        <dt class="text-gray-500">{{ __('accounting.period') }}</dt><dd>{{ $period->name }} · {{ $period->starts_on->isoFormat('L') }} – {{ $period->ends_on->isoFormat('L') }}</dd>
        <dt class="text-gray-500">{{ __('statements.period.status') }}</dt><dd>{{ __('accounting.periods.statuses.'.$period->status) }}</dd>
        @if ($period->closed_at)
            <dt class="text-gray-500">{{ __('statements.period.closed_at') }}</dt><dd>{{ $period->closed_at->isoFormat('LLL') }}</dd>
        @endif
        @if ($closedBy)
            <dt class="text-gray-500">{{ __('statements.period.closed_by') }}</dt><dd>{{ $closedBy }}</dd>
        @endif
        @if ($period->reopened_reason)
            <dt class="text-gray-500">{{ __('statements.period.reopened') }}</dt><dd style="white-space:pre-wrap">{{ $period->reopened_reason }}</dd>
        @endif
        @if ($centers !== [])
            <dt class="text-gray-500">{{ __('statements.period.active') }}</dt><dd>{{ implode(', ', $centers) }}</dd>
        @endif
    </dl>
    @if ($keys !== [])
        <div>
            <p class="font-semibold">{{ __('statements.period.keys') }}</p>
            @foreach ($keys as $source => $rules)
                <p class="mt-1">{{ __('accounting.periods.key_of', ['name' => $source]) }}</p>
                <ul class="list-disc ps-5">@foreach ($rules as $rule)<li>{{ $rule }}</li>@endforeach</ul>
            @endforeach
        </div>
    @endif
    @if ($preview !== null)
        <div>
            <p class="font-semibold">{{ __('statements.period.preview') }}</p>
            @include('filament.accounting.closing-preview', ['preview' => $preview])
        </div>
    @endif
</div>
