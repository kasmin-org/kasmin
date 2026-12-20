@php($money = fn (int $c) => \App\Support\Accounting\Money::format($c))
<div class="space-y-3 text-sm" data-entry>
    <p><strong>{{ __('accounting.number_short') }} {{ $entry->number }}</strong> · {{ $entry->date->isoFormat('L') }} · {{ $entry->text }}@if ($entry->receipt) · {{ __('accounting.receipt') }}: {{ $entry->receipt }}@endif</p>
    {{-- Where the booking comes from, with a link to the document. --}}
    @php($document = \App\Filament\Support\BookingLinks::document($entry))
    <p data-origin>{{ __('bookings.origin') }}: {{ \App\Support\Accounting\Origins::label(\App\Support\Accounting\Origins::of($entry)) }}@if ($document) · <a class="underline" href="{{ $document['url'] }}">{{ $document['label'] }}</a>@endif</p>
    @php($created = $entry->getAttribute('created_at'))
    @if ($created)<p class="text-gray-500">{{ ($by ?? null) ? __('statements.receipt.booked_by', ['date' => $created->isoFormat('LLL'), 'name' => $by->fullName()]) : __('statements.receipt.booked_on', ['date' => $created->isoFormat('LLL')]) }}@if ($entry->receipt_path) · <a class="underline" href="{{ route('admin.journal-entries.receipt', $entry->id) }}" target="_blank" rel="noopener">{{ __('statements.receipt.show') }}</a>@endif</p>@endif
    @if ($entry->receipt_deleted_at)<p class="text-gray-500" data-receipt-deleted>{{ __('accounting.retention.deleted', ['date' => $entry->receipt_deleted_at->isoFormat('L')]) }}</p>@endif
    @if ($entry->reverses_id)<p class="text-gray-500">{{ __('accounting.is_reversal', ['number' => $entry->reverses?->number]) }}</p>@endif
    @if ($entry->reversal)<p class="text-gray-500">{{ __('accounting.was_reversed', ['number' => $entry->reversal->number]) }}</p>@endif
    <div class="overflow-x-auto"><table class="w-full">
        <thead><tr><th class="py-1" style="text-align:start">{{ __('accounting.account') }}</th><th class="py-1" style="text-align:start">{{ __('accounting.cost_center') }} / {{ __('accounting.fund') }}</th><th class="py-1" style="text-align:end">{{ __('accounting.debit') }}</th><th class="py-1" style="text-align:end">{{ __('accounting.credit') }}</th></tr></thead>
        <tbody>
        @foreach ($entry->lines as $line)
            <tr class="border-t border-gray-200 dark:border-white/10">
                <td class="py-1">{{ $line->account?->label() }}@if ($line->deferredAccount) <span class="text-gray-500" data-deferred>→ {{ $line->deferredAccount->label() }}</span>@endif @if ($line->person) <span class="text-gray-500">· {{ $line->person->fullName() }}</span>@endif @if ($line->supplier) <span class="text-gray-500">· {{ $line->supplier->name }}</span>@endif @if ($line->organisation) <span class="text-gray-500">· {{ $line->organisation->name }}</span>@endif @if ($line->event) <span class="text-gray-500" data-event>· {{ __('accounting.event') }}: {{ $line->event->title }}</span>@endif @if ($line->text)<br><span class="text-gray-500">{{ $line->text }}</span>@endif</td>
                <td class="py-1">{{ $line->costCenter?->name ?? $line->fund?->name ?? '' }}</td>
                <td class="py-1" style="text-align:end;white-space:nowrap">{{ $line->debit_cents ? $money($line->debit_cents) : '' }}</td>
                <td class="py-1" style="text-align:end;white-space:nowrap">{{ $line->credit_cents ? $money($line->credit_cents) : '' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    {{-- Account or cost centre changed afterwards: the old values stay readable at the booking. --}}
    @foreach (\App\Support\Accounting\LineChanges::notes($entry) as $note)
        <p class="text-gray-500" data-line-change>{{ $note }}</p>
    @endforeach
</div>
