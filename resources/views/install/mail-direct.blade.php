{{-- Step 6, "directly": what the checks found, and the record for DKIM. Also the answer to a request of the script. --}}
@php
    $report = $mailStep->direct() ? $mailStep->report() : null;
    $dkim = $report?->result('dkim');
    $ticked = $mailStep->typed('dkim') === '1';
    $wrong = $said['fields'] ?? [];
    $made = $mailStep->key()->madeAt();
@endphp
<x-mail-check.styles />
<div class="space-y-3 text-sm" data-direct-checks data-old="{{ $mailStep->direct() && ! $mailStep->reportIsOld() ? '0' : '1' }}">
    {{-- The script checks by itself; without it there is a button. --}}
    <p class="mc-note" data-checking hidden>{{ __('mail_check.checking') }}</p>
    @if ($report === null)
        <noscript><button type="submit" name="check" value="all" formnovalidate class="ki-btn ki-secondary">{{ __('mail_check.check_all') }}</button></noscript>
    @else
        <x-mail-check.list :report="$report" :only="['port', 'name', 'mx', 'spf']" mode="form">
            <button type="submit" name="action" value="use_server" formnovalidate class="ki-btn" data-use-mail-server>{{ __('mail_check.use_mail_server') }}</button>
        </x-mail-check.list>
        @if ($report->portOpen() && $report->domain !== '')
            <div class="ki-box space-y-3" data-dkim>
                @if ($dkim?->code === 'unsupported')
                    <p>{{ $dkim->sentence() }}</p>
                @else
                    <div>
                    <label class="flex items-start gap-3">
                        <input type="checkbox" name="dkim" value="1" @checked($ticked) id="dkim" class="mt-1" style="width:1.25rem;height:1.25rem;flex:none;accent-color:var(--ks-primary)" data-mail-field data-dkim-switch>
                        <span><span class="text-base font-semibold">{{ __('install.mail.dkim') }}</span><span class="ki-hint block">{{ __('install.mail.dkim_hint') }}</span></span>
                    </label>
                    @if (! $ticked)<noscript><button type="submit" name="check" value="dkim" formnovalidate class="ki-btn ki-secondary mt-3">{{ __('install.mail.dkim_show') }}</button></noscript>@endif
                    </div>
                    @if ($ticked)
                        <x-install.field name="dkim_selector" :label="__('install.mail.selector')" :value="$mailStep->typed('dkim_selector')" :error="$wrong['dkim_selector'] ?? null" :hint="__('install.mail.selector_hint')" maxlength="63"
                            autocomplete="off" autocapitalize="none" spellcheck="false" style="max-width:16rem" data-mail-field data-dkim-selector />
                        @if ($dkim?->proposal !== null)
                            @if ($made !== null && $dkim->code !== 'right')<p data-dkim-made>{{ __('install.mail.'.($mailStep->key()->replaced() ? 'dkim_key_again' : 'dkim_key'), ['date' => $made->isoFormat('LL')]) }}</p>@endif
                            <x-mail-check.dkim :result="$dkim" mode="form" />
                        @endif
                    @endif
                @endif
            </div>
            <x-mail-check.list :report="$report" :only="['dmarc']" mode="form" />
        @endif
        @if ($report->portOpen())
            @if ($report->domain !== '')<x-mail-check.summary :report="$report" />@endif
            @if (! $report->canSend())<p class="ki-hint" data-dns-later>{{ __('install.mail.dns_later') }}</p>@endif
            <div class="mc"><x-mail-check.button mode="form" /></div>
        @endif
    @endif
</div>
