{{--
    Step 6: the message of the last action, the code, and the buttons. Also the answer to a request of the script. With port 25 closed "Send code"
    (data-blocked) hides only while "directly" is chosen – by CSS, so that it comes with the other choice also without JavaScript.
--}}
@php
    $proved = $mailStep->proved();
    $open = ! $proved && $mailStep->codeOpen();
    $report = $mailStep->direct() ? $mailStep->report() : null;
    $blocked = $report !== null && ! $report->portOpen(); // the way out stands next to the check
    $wait = $mailStep->wait();
    $wrong = $said['fields']['code'] ?? null;
    $text = $said['text'] ?? '';
@endphp
<div class="space-y-4" data-code-state="{{ $proved ? 'proved' : ($open ? 'open' : 'none') }}">
    {{-- One message at a time: what the last action found, else where things are. --}}
    @if ($text !== '')
        <div class="{{ ['ok' => 'ki-ok', 'problem' => 'ki-error'][$said['kind']] ?? 'ki-warning' }} text-sm" role="{{ $said['kind'] === 'problem' ? 'alert' : 'status' }}" data-mail-said="{{ $said['kind'] }}">
            <p>{{ $said['kind'] === 'ok' ? '✓ ' : '' }}{{ $text }}</p>
            @if ($said['details'] !== null)
                <details class="mt-1"><summary class="cursor-pointer">{{ __('mail.technical_details') }}</summary><p class="mt-1 font-mono text-xs" style="overflow-wrap:anywhere">{{ $said['details'] }}</p></details>
            @endif
        </div>
    @endif
    @if ($open && ! in_array($said['kind'] ?? null, ['ok', 'unsure'], true))
        <p class="ki-ok text-sm" data-code-on-its-way>{{ __('install.mail.code_open', ['to' => $mailStep->to]) }}</p>
    @endif
    <p class="ki-warning text-sm" role="status" data-mail-changed hidden>{{ __('install.mail.changed') }}</p>

    @if ($proved)
        <p class="ki-ok text-sm" role="status" data-mail-proved>✓ {{ __('install.mail.proved', ['to' => $mailStep->to]) }}</p>
    @elseif ($open)
        <div data-code-box>
            <label for="code" class="mb-1 block text-sm font-medium">{{ __('install.mail.code') }}</label>
            <input name="code" id="code" class="ki-input ki-code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" spellcheck="false" aria-describedby="code-error code-hint" @if ($wrong !== null) aria-invalid="true" @endif>
            <x-install.error name="code" :text="$wrong" />
            <span class="ki-hint mt-1 block text-sm" id="code-hint">{{ __('install.mail.code_hint', ['minutes' => \App\Support\Install\MailStep::CODE_MINUTES]) }}</span>
            <div class="mt-3 text-sm">
                <p><strong>{{ __('install.mail.not_arrived') }}</strong> {{ __('install.mail.not_arrived_text') }}</p>
                <p class="flex flex-wrap gap-x-5">
                    <button type="submit" name="action" value="send" formnovalidate class="ki-link" data-send-again data-wait="{{ $wait }}">{{ __('install.mail.send_again') }}</button>
                    <button type="submit" name="action" value="address" formnovalidate class="ki-link" data-change-address>{{ __('install.mail.change_address') }}</button>
                </p>
            </div>
        </div>
    @endif
    <p class="text-sm" data-send-box @if ($blocked) data-blocked @endif @if ($proved || $open) hidden @endif>
        {{ __('install.mail.to') }} <strong style="overflow-wrap:anywhere" data-code-to>{{ $mailStep->to }}</strong>.
        <button type="submit" name="action" value="address" formnovalidate class="ki-link" data-change-address>{{ __('install.mail.change_address') }}</button>
    </p>

    <div class="flex flex-wrap justify-between gap-3 pt-2">
        <button type="submit" name="action" value="back" formnovalidate class="ki-btn ki-secondary" data-back>← {{ __('setup.common.back') }}</button>
        <button type="submit" name="action" value="send" formnovalidate class="ki-btn" data-send @if ($blocked) data-blocked @endif @if ($proved || $open) hidden @endif>{{ __('install.mail.send') }}</button>
        @if ($proved || $open)<button type="submit" name="action" value="next" formnovalidate class="ki-btn" data-next>{{ __('setup.common.next') }}</button>@endif
    </div>
</div>
