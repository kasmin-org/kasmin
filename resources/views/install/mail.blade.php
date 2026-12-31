{{--
    Step 6: how Kasmin sends its mails. The choice shows the fields of one way or the other by CSS alone, so it works without JavaScript. The
    parts "mail-direct" (the checks) and "mail-result" (message, code, buttons) are also the answer to a request of the script (mail-script).
--}}
@php
    $wrong = $said['fields'] ?? [];
    $sending = \App\Support\System\Docs::url('installation/mail-server').'#'.(app()->getLocale() === 'de' ? 'direkt-versenden' : 'sending-directly');
@endphp
<style>
    .ki-ways { display: grid; gap: .5rem; }
    .ki-way { display: flex; gap: .75rem; align-items: flex-start; padding: .75rem 1rem; border: 1px solid var(--ks-field); border-radius: .625rem; cursor: pointer; }
    .ki-way input { width: 1.25rem; height: 1.25rem; margin-top: .15rem; flex: none; accent-color: var(--ks-primary); }
    .ki-way:hover { background: var(--ks-page); }
    .ki-way:has(input:checked) { border-color: var(--ks-primary); box-shadow: inset 0 0 0 1px var(--ks-primary); background: var(--ks-step-current-bg); }
    .ki-way:focus-within { outline: 3px solid var(--ks-focus); outline-offset: 2px; }
    .ki-way input:focus-visible { outline: none !important; }
    form:has([name=delivery][value=direct]:checked) [data-only=smtp], form:has([name=delivery][value=smtp]:checked) [data-only=direct], form:has([name=delivery][value=direct]:checked) [data-blocked] { display: none; }
    .ki-server { display: grid; grid-template-columns: minmax(0, 1fr) 6.5rem; gap: .75rem; }
    .ki-link { background: none; border: 0; padding: .25rem 0; min-height: 1.5rem; color: var(--ks-link); font: inherit; font-weight: 600; text-decoration: underline; text-underline-offset: .15em; cursor: pointer; }
    .ki-link:disabled { color: var(--ks-muted); text-decoration: none; cursor: default; }
    .ki-busy::before { content: ''; width: 1em; height: 1em; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: ki-turn 1s linear infinite; }
    @keyframes ki-turn { to { transform: rotate(1turn); } }
    @media (prefers-reduced-motion: reduce) { .ki-busy::before { animation: none; } }
    @media (max-width: 48rem) { .ki-link { min-height: 2.75rem; } .ki-install .ki-chip { min-height: 2.75rem; padding-inline: .75rem; } }
</style>
<p class="sr-only" role="status" data-mail-live></p>
@if ($mailGiven)
    <p class="ki-ok text-sm" data-mail-given>{{ __('install.mail.given') }}</p>
@endif
<fieldset data-mail>
    <legend class="mb-2 text-sm font-semibold">{{ __('install.mail.legend') }}</legend>
    <div class="ki-ways">
        @foreach (['smtp', 'direct'] as $way)
            <label class="ki-way">
                <input type="radio" name="delivery" value="{{ $way }}" @checked($mail['delivery'] === $way) data-mail-field data-delivery>
                <span><span class="font-semibold">{{ __('install.mail.'.$way) }}</span>@if ($way === 'smtp') ({{ __('install.mail.smtp_recommended') }})@endif
                    <span class="ki-hint block text-sm">{{ __('install.mail.'.$way.'_hint') }}</span></span>
            </label>
        @endforeach
    </div>
</fieldset>

<div class="space-y-3" data-only="smtp">
    <div class="ki-server">
        <x-install.field name="smtp_host" :label="__('install.mail.host')" :value="$mail['smtp_host']" :error="$wrong['smtp_host'] ?? null" maxlength="255" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="smtp.example.org" pattern="[A-Za-z0-9.\-]+|\[[0-9A-Fa-f:.]+\]" :data-message="__('install.mail.host_invalid')" data-mail-field />
        <x-install.field name="smtp_port" :label="__('install.mail.port')" :value="$mail['smtp_port']" :error="$wrong['smtp_port'] ?? null" inputmode="numeric" maxlength="5" autocomplete="off" pattern="[1-9][0-9]{0,3}|[1-5][0-9]{4}|6[0-4][0-9]{3}|65[0-4][0-9]{2}|655[0-2][0-9]|6553[0-5]" :data-message="__('check.port')" data-mail-field />
    </div>
    @if ($mailProposals !== [])
        {{-- Only names that resolve, each with where it comes from. --}}
        <div class="text-sm" data-mail-suggestions>
            <p>{{ __('install.mail.suggestions') }}</p>
            <ul class="mt-1 space-y-1">
                @foreach ($mailProposals as $proposal)
                    <li><button type="button" class="ki-chip font-mono text-xs" data-suggest="{{ $proposal['host'] }}" data-port="{{ $proposal['port'] }}" data-encryption="{{ $proposal['encryption'] }}" data-local="{{ $proposal['local'] ? '1' : '0' }}">{{ $proposal['host'] }}</button>
                        <span class="ki-hint" data-origin>– {{ $proposal['origin'] }}</span></li>
                @endforeach
            </ul>
        </div>
    @endif
    <div>
        <label for="smtp_encryption" class="mb-1 block text-sm font-medium">{{ __('install.mail.encryption') }}</label>
        <select name="smtp_encryption" id="smtp_encryption" class="ki-input" aria-describedby="smtp_encryption-hint" data-mail-field>
            @foreach (\App\Support\Mail\MailEncryption::options() as $value => $label)
                <option value="{{ $value }}" @selected($mail['smtp_encryption'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <x-install.error name="smtp_encryption" :text="$wrong['smtp_encryption'] ?? null" />
        <span class="ki-hint mt-1 block text-sm" id="smtp_encryption-hint">{{ __('install.mail.encryption_hint') }}</span>
    </div>
    {{-- A port of the other kind of TLS – a hint, no refusal. --}}
    <p class="ki-warning text-sm" role="status" data-port-mismatch @unless (\App\Support\Mail\MailEncryption::mismatch($mail['smtp_encryption'], $mail['smtp_port'])) hidden @endunless>{{ __('install.mail.port_mismatch') }}</p>
    <p class="ki-warning text-sm" role="alert" data-mail-warning data-own="{{ implode(' ', $ownHosts) }}" data-check="{{ route('install.mail_host') }}" @unless ($mailWarning) hidden @endunless>{{ __('install.mail.unencrypted_warning') }}</p>
    <div class="grid gap-3 sm:grid-cols-2">
        <x-install.field name="smtp_username" :label="__('install.mail.username')" :value="$mail['smtp_username']" :error="$wrong['smtp_username'] ?? null" maxlength="255" autocomplete="off" autocapitalize="none" spellcheck="false" data-mail-field />
        <x-install.field type="password" name="smtp_password" :label="__('install.mail.password')" :error="$wrong['smtp_password'] ?? null" maxlength="255" autocomplete="new-password" data-mail-field
            :hint="__('install.mail.'.($mailStep->hasPassword() ? 'password_kept' : ($passwordGiven ? 'password_given' : 'password_hint')))" />
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2">
    <x-install.field type="email" name="mail_from_address" :label="__('install.mail.from_address')" :value="$mail['mail_from_address']" :error="$wrong['mail_from_address'] ?? null" maxlength="254"
        autocomplete="off" placeholder="{{ $senderAddresses[0] ?? 'kasmin@example.org' }}" data-sender-address data-mail-field>
        <span class="ki-hint mt-1 block text-sm" id="mail_from_address-hint"><span data-only="smtp">{{ __('install.mail.from_address_hint') }}</span><span data-only="direct">{{ __('install.mail.from_address_hint_direct') }}</span></span>
        {{-- Proposals from the domain of this installation, never another one; the user name when it is an address. --}}
        <p class="mt-1 flex flex-wrap items-center gap-1 text-sm" data-sender-suggestions @if ($senderAddresses === []) hidden @endif>
            <span class="ki-hint">{{ __('install.mail.sender_proposals') }}</span>
            @foreach ($senderAddresses as $address)
                <button type="button" class="ki-chip font-mono text-xs" data-sender="{{ $address }}">{{ $address }}</button>
            @endforeach
            <button type="button" class="ki-chip font-mono text-xs" data-sender-user hidden></button>
        </p>
    </x-install.field>
    <x-install.field name="mail_from_name" :label="__('install.mail.from_name')" :value="$mail['mail_from_name']" :error="$wrong['mail_from_name'] ?? null" maxlength="120" autocomplete="off"
        :hint="__('install.mail.from_name_default')" data-sender-name data-mail-field />
</div>

<div data-only="direct">
    <p class="mb-3 text-sm"><a href="{{ $sending }}" target="_blank" rel="noopener">{{ __('install.mail.direct_docs') }}</a></p>
    <div id="mail-direct" tabindex="-1" style="outline-offset:.5rem">@include('install.mail-direct')</div>
</div>

<div id="mail-result" tabindex="-1">@include('install.mail-code')</div>
@include('install.mail-script')
@vite('resources/js/code-field.js')
