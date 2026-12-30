@props(['status'])
<span class="mc-icon" data-status="{{ $status }}" role="img" aria-label="{{ __('mail_check.states.'.$status) }}"><span aria-hidden="true">{{ ['ok' => '✓', 'error' => '✕', 'warning' => '!', 'info' => 'i'][$status] ?? 'i' }}</span></span>
