{{--
    "Save the key" on the backups page. One step after the other, without loading the page again (resources/js/key-backup.js): how, a password for the
    file, then – unless the login is fresh – "send the code", and only then the field for it. The server decides each time whether a code is needed.
    The key never comes into this page by itself: only the answer to the person who has confirmed carries it, and leaving the page removes it.
--}}
@php($step = $keyBackup['step'])
<x-filament::section :heading="__('system.key_backup.title')" :description="__('system.key_backup.intro')" id="key-backup">
    <div class="space-y-4 text-sm" style="max-width:40rem" wire:ignore data-key-backup data-step="{{ $step }}" data-fresh="{{ $keyBackup['fresh'] }}" data-code-url="{{ route('admin.backups.key.code') }}"
         data-texts="{{ json_encode(['again' => __('system.key_backup.send_again'), 'againIn' => __('system.key_backup.send_again_in'), 'sent' => __('system.key_backup.code_sent'), 'often' => __('system.key_backup.too_often'),
             'session' => __('system.key_backup.session_over'), 'silent' => __('system.key_backup.no_answer')]) }}">
        <p class="field-notice" data-kind="{{ $keyBackup['saved'] !== null ? 'ok' : 'warning' }}" role="status" data-key-state {{ $keyBackup['saved'] !== null ? 'data-key-saved' : 'data-key-never' }}>{{ $keyBackup['saved'] ?? __('system.key_backup.never') }}</p>
        <form method="post" action="{{ route('admin.backups.key') }}" class="space-y-4" novalidate data-key-form>@csrf
            <fieldset>
                <legend class="mb-1 font-medium">{{ __('system.key_backup.how') }}</legend>
                <label class="flex items-start gap-2 py-2"><input type="radio" name="how" value="file" checked class="mt-1"> <span>{{ __('system.key_backup.how_file_choice') }}</span></label>
                <label class="flex items-start gap-2 py-2"><input type="radio" name="how" value="shown" class="mt-1"> <span>{{ __('system.key_backup.how_shown_choice') }}</span></label>
            </fieldset>
            <div data-key-how="file">
                @if ($keyBackup['canEncrypt'])
                    <x-password-fields :label="__('system.key_backup.password')" :again="__('system.key_backup.password_again')" :min="\App\Support\System\KeyBackup::MIN_PASSWORD" :max="\App\Support\System\KeyBackup::MAX_PASSWORD"
                        :hint="__('system.key_backup.password_hint', ['min' => \App\Support\System\KeyBackup::MIN_PASSWORD])" :empty="__('system.key_backup.password_empty')" />
                @else
                    <p class="field-notice" data-kind="warning" data-no-sodium>{{ __('system.key_backup.no_sodium') }}</p>
                @endif
            </div>

            <p class="field-notice" data-kind="error" role="alert" tabindex="-1" data-key-problem hidden></p>
            <div class="space-y-3" data-key-step="fresh" @if ($step !== 'fresh') hidden @endif>
                <p>{{ __('system.key_backup.fresh') }}</p>
                <x-filament::button type="submit"><span data-key-how="file">{{ __('system.key_backup.download') }}</span><span data-key-how="shown" hidden>{{ __('system.key_backup.show') }}</span></x-filament::button>
            </div>
            <div class="space-y-3" data-key-step="mail" @if ($step !== 'mail') hidden @endif>
                <p>{{ \App\Support\View\StrongTrans::make('system.key_backup.mail_hint', ['minutes' => \App\Support\Auth\Reconfirm::CODE_MINUTES], ['address' => $keyBackup['address']]) }}</p>
                <x-filament::button type="submit">{{ __('system.key_backup.send_code') }}</x-filament::button>
            </div>
            <div class="space-y-3" data-key-step="code" @if ($step !== 'code') hidden @endif>
                <p class="field-notice" data-kind="ok" role="status" data-key-sent>{{ __('system.key_backup.code_sent', ['address' => $keyBackup['address']]) }}</p>
                <div>
                    <label for="key-code" class="mb-1 block font-medium">{{ __('system.key_backup.code_mail') }}</label>
                    <x-code-field id="key-code" class="kasmin-input" required describedby="key-code-hint" />
                    <p id="key-code-hint" class="field-hint">{{ __('check.code.hint') }}</p>
                </div>
                <x-filament::button type="submit">{{ __('system.key_backup.submit') }}</x-filament::button>
                <p>{{ __('system.key_backup.not_arrived') }} <button type="button" class="inline-flex min-h-11 items-center underline disabled:text-gray-500 disabled:no-underline dark:disabled:text-gray-400" data-key-again>{{ __('system.key_backup.send_again') }}</button></p>
            </div>
        </form>

        <div class="field-notice space-y-2" data-kind="ok" tabindex="-1" role="status" data-key-file hidden>
            <p>{{ __('system.key_backup.downloaded') }}</p>
            <p><a class="inline-flex min-h-11 items-center underline" style="overflow-wrap:anywhere" href="#key-backup" data-key-link></a></p>
        </div>
        <section class="space-y-2" tabindex="-1" aria-labelledby="key-shown-title" data-key-shown hidden>
            <h3 id="key-shown-title" class="font-semibold">{{ __('system.key_backup.shown_title') }}</h3>
            <p>{{ __('system.key_backup.shown_intro') }}</p>
            <pre class="kasmin-input" style="white-space:pre-wrap;overflow-wrap:anywhere;user-select:all;-webkit-user-select:all" data-key></pre>
            <p class="field-notice" data-kind="warning">{{ __('system.key_backup.shown_warning') }}</p>
            <x-filament::button type="button" color="gray" data-key-hide>{{ __('system.key_backup.shown_done') }}</x-filament::button>
        </section>
        <p class="field-hint">{{ __('system.key_backup.fingerprint', ['fingerprint' => \App\Support\System\KeyBackup::fingerprint()]) }}</p>
        <p class="field-hint">{{ __('system.key_backup.not_api') }} <a class="underline" href="{{ $keyDocs }}" target="_blank" rel="noopener">{{ __('system.status.docs') }}</a></p>
    </div>
    @vite('resources/js/key-backup.js')
</x-filament::section>
