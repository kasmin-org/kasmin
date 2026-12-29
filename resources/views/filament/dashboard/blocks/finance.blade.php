@php($money = fn (int $c) => \App\Models\Invoice::money($c))
<ul class="kasmin-rows">
    <li><a href="{{ \App\Filament\Resources\Invoices\InvoiceResource::getUrl('index') }}">{{ \Illuminate\Support\Str::ucfirst(__('dashboard.open')) }}</a><span>{{ $finance['open']['count'] }} ({{ $money($finance['open']['cents']) }})</span></li>
    <li @if ($finance['overdue']['count'] > 0) data-bad @endif><a href="{{ \App\Filament\Resources\Invoices\InvoiceResource::getUrl('index', ['filters' => ['overdue' => ['isActive' => true]]]) }}">{{ \Illuminate\Support\Str::ucfirst(__('dashboard.overdue')) }}</a><span>{{ $finance['overdue']['count'] }} ({{ $money($finance['overdue']['cents']) }})</span></li>
    <li><a href="{{ \App\Filament\Resources\Payments\PaymentResource::getUrl('index') }}">{{ __('dashboard.todo.unmatched_payments') }}</a><span>{{ $finance['unmatched'] }}</span></li>
    <li><span>{{ __('dashboard.last_import') }}</span><span>{{ $finance['last_import'] ? \Illuminate\Support\Carbon::parse($finance['last_import'])->diffForHumans() : '–' }}</span></li>
</ul>
