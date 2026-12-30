{{-- E-mail sending, "directly", DKIM: the record to enter and whether the DNS has it. --}}
@php $report = $this->mailReport(); $result = $report?->result('dkim'); @endphp
@if ($result !== null && $result->proposal !== null)
    <x-mail-check.dkim :result="$result" :at="\App\Support\LocalTime::local($report->checkedAt())?->isoFormat('LT')" />
@else
    <p class="text-sm" role="status">{{ __('mail_check.checking') }}</p>
@endif
