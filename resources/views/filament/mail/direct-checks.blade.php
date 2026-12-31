{{-- E-mail sending, "directly": what the checks found; they start by themselves when there is no result yet. --}}
@php $report = $this->mailReport(); @endphp
<x-mail-check.styles />
<div class="mc space-y-3" data-direct-checks>
    @if ($this->mailReportIsOld())
        <div wire:key="mail-check-start-{{ md5(json_encode([$this->data['from_address'] ?? '', $report?->fingerprint])) }}" x-data x-init="$wire.checkMail()"></div>
    @endif
    <p class="mc-note" role="status" @if ($report !== null) wire:loading wire:target="checkMail" @endif data-checking>{{ __('mail_check.checking') }}</p>
    @if ($report !== null)
        <x-mail-check.list :report="$report" :only="['port', 'name', 'mx', 'spf']">
            <button type="button" class="mc-button" wire:click="$set('data.delivery', 'smtp')" data-use-mail-server>{{ __('mail_check.use_mail_server') }}</button>
        </x-mail-check.list>
        @if ($report->portOpen())<x-mail-check.list :report="$report" :only="['dmarc']" />@endif
        <x-mail-check.summary :report="$report" />
        <div class="mc-foot">
            <x-mail-check.button />
            <span class="mc-note">{{ __('mail_check.checked_at', ['time' => \App\Support\LocalTime::local($report->allCheckedAt())?->isoFormat('LLL')]) }}</span>
        </div>
    @endif
</div>
