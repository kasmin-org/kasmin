{{-- Whether mails can be sent directly, in one sentence. --}}
@props(['report'])
<x-mail-check.styles />
<div {{ $attributes->class('mc') }}><p class="mc-summary" role="status" data-status="{{ $report->canSend() ? 'ok' : 'error' }}" data-mail-summary="{{ $report->summary() }}">{{ __('mail_check.summary.'.$report->summary()) }}</p></div>
