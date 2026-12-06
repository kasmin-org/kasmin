<x-filament-panels::page>
    <x-filament::section :heading="__('system.backup.title')" :description="__('system.backup.intro')">
        <div data-backups class="text-sm">
            @if ($remote !== null)
                <p class="mb-3 rounded-lg p-3" style="background:{{ $remote['ok'] === false ? '#fde2e2;color:#7f1d1d' : '#e8f5e9;color:#14501c' }}">
                    {{ $remote['ok'] === null ? __('system.backup.remote_never') : ($remote['ok'] ? __('system.backup.remote_ok', ['time' => \Illuminate\Support\Carbon::parse($remote['at'])->diffForHumans()]) : __('system.backup.remote_failed', ['time' => \Illuminate\Support\Carbon::parse($remote['at'])->diffForHumans(), 'error' => $remote['error']])) }}
                </p>
            @else
                <p class="mb-3 rounded-lg p-3" style="background:#fdf0d5;color:#7a4b00">{{ __('system.backup.remote_off') }}</p>
            @endif
            <form method="post" action="{{ route('admin.backups.create') }}" class="mb-3">@csrf
                <x-filament::button type="submit" color="gray">{{ __('system.backup.now') }}</x-filament::button>
            </form>
            @forelse ($backups as $b)
                <div style="display:flex;flex-wrap:wrap;gap:.25rem 1rem;padding:.35rem 0;border-bottom:1px solid rgba(0,0,0,.06)">
                    <span style="flex:1 1 16rem;min-width:0;overflow-wrap:anywhere">{{ $b['name'] }}</span>
                    <span>{{ $b['at']->isoFormat('L LT') }} · {{ number_format($b['size'] / 1048576, 1) }} MB</span>
                    <span><a class="underline" href="{{ route('admin.backups.download', $b['name']) }}">{{ __('system.backup.download') }}</a>@if ($passphrase) · <a class="underline" href="{{ route('admin.backups.download', [$b['name'], 'encrypted' => 1]) }}">{{ __('system.backup.download_encrypted') }}</a>@endif</span>
                </div>
            @empty
                <p>{{ __('system.status.backup_none') }}</p>
            @endforelse
            @if ($restore)
                <details class="mt-4" data-restore>
                    <summary class="cursor-pointer font-semibold">{{ __('system.restore.title') }}</summary>
                    <p class="my-2 rounded-lg p-3" style="background:#fde2e2;color:#7f1d1d">{{ __('system.restore.warning') }} {{ __('system.restore.warning_shared') }}</p>
                    <form method="post" action="{{ route('admin.backups.restore') }}" enctype="multipart/form-data" style="display:grid;gap:.5rem;max-width:28rem">@csrf
                        <label>{{ __('system.restore.from_list') }}
                            <select name="name" style="display:block;width:100%;border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.5rem .75rem;background:transparent">
                                <option value="">–</option>
                                @foreach ($backups as $b)<option value="{{ $b['name'] }}">{{ $b['name'] }} · {{ $b['at']->isoFormat('L LT') }}</option>@endforeach
                            </select></label>
                        <label>{{ __('system.restore.or_file') }}<input type="file" name="file" accept=".gz,.enc" style="display:block"></label>
                        <input type="password" name="passphrase" autocomplete="off" placeholder="{{ __('system.backup.passphrase_optional') }}" style="border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.5rem .75rem;background:transparent">
                        <label>{{ \App\Support\View\StrongTrans::make('system.restore.type_word', [], ['word' => __('system.restore.word')]) }}
                            <input name="confirm" required autocomplete="off" style="display:block;width:100%;border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.5rem .75rem;background:transparent"></label>
                        <div><x-filament::button type="submit" color="danger">{{ __('system.restore.button') }}</x-filament::button></div>
                    </form>
                </details>
            @endif
            <details class="mt-4">
                <summary class="cursor-pointer font-semibold">{{ __('system.backup.decrypt') }}</summary>
                <p class="my-2">{{ __('system.backup.decrypt_hint') }}</p>
                <form method="post" action="{{ route('admin.backups.decrypt') }}" enctype="multipart/form-data" style="display:grid;gap:.5rem;max-width:28rem">@csrf
                    <input type="file" name="file" required accept=".enc">
                    <input type="password" name="passphrase" autocomplete="off" placeholder="{{ __('system.backup.passphrase_optional') }}" style="border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.5rem .75rem;background:transparent">
                    <div><x-filament::button type="submit" color="gray">{{ __('system.backup.decrypt_button') }}</x-filament::button></div>
                </form>
            </details>
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('system.key_backup.title')" :description="__('system.key_backup.intro')" id="key-backup">
        @php $field = 'display:block;width:100%;border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.5rem .75rem;background:transparent'; @endphp
        <div class="space-y-3 text-sm" data-key-backup>
            @if ($keyBackup['saved'] !== null)
                <p class="rounded-lg p-3" style="background:#e8f5e9;color:#14501c" data-key-saved>{{ __('system.key_backup.saved', ['date' => $keyBackup['saved']['at']->isoFormat('LL'), 'name' => $keyBackup['saved']['name'], 'how' => __('system.key_backup.how_'.$keyBackup['saved']['how'])]) }}</p>
            @else
                <p class="rounded-lg p-3" style="background:#fdf0d5;color:#7a4b00" data-key-never>{{ __('system.key_backup.never') }}</p>
            @endif
            @if ($keyBackup['errors'] !== [])
                <div class="rounded-lg p-3" style="background:#fde2e2;color:#7f1d1d" role="alert" data-key-errors>@foreach ($keyBackup['errors'] as $error)<p>{{ $error }}</p>@endforeach</div>
            @endif
            @if ($keyBackup['method'] === 'mail')
                <form method="post" action="{{ route('admin.backups.key.code') }}" data-key-code>@csrf
                    <p class="mb-2">{{ __('system.key_backup.mail_hint') }}</p>
                    <x-filament::button type="submit" color="gray" size="sm">{{ __('system.key_backup.send_code') }}</x-filament::button>
                </form>
            @endif
            <form method="post" action="{{ route('admin.backups.key') }}" style="display:grid;gap:.6rem;max-width:30rem" x-data="{ how: @js((string) old('how', 'file')) }" data-key-form>@csrf
                <fieldset>
                    <legend class="mb-1 font-medium">{{ __('system.key_backup.how') }}</legend>
                    <label class="flex items-start gap-2 py-1"><input type="radio" name="how" value="file" x-model="how" @disabled(! $keyBackup['canEncrypt']) class="mt-1"> <span>{{ __('system.key_backup.how_file_choice') }}@unless ($keyBackup['canEncrypt']) <span class="text-gray-500">({{ __('system.key_backup.no_sodium') }})</span>@endunless</span></label>
                    <label class="flex items-start gap-2 py-1"><input type="radio" name="how" value="shown" x-model="how" class="mt-1"> <span>{{ __('system.key_backup.how_shown_choice') }}</span></label>
                </fieldset>
                <template x-if="how === 'file'">
                    <div style="display:grid;gap:.6rem">
                        <label>{{ __('system.key_backup.password') }}<input type="password" name="password" autocomplete="new-password" minlength="{{ \App\Support\System\KeyBackup::MIN_PASSWORD }}" required style="{{ $field }}"></label>
                        <label>{{ __('system.key_backup.password_again') }}<input type="password" name="password_confirmation" autocomplete="new-password" required style="{{ $field }}"></label>
                        <p class="text-gray-500">{{ __('system.key_backup.password_hint', ['min' => \App\Support\System\KeyBackup::MIN_PASSWORD]) }}</p>
                    </div>
                </template>
                <label>{{ __($keyBackup['method'] === 'totp' ? 'system.key_backup.code_totp' : 'system.key_backup.code_mail') }}
                    <input name="code" required autocomplete="one-time-code" inputmode="{{ $keyBackup['method'] === 'totp' ? 'numeric' : 'text' }}" maxlength="20" style="{{ $field }}"></label>
                <div><x-filament::button type="submit">{{ __('system.key_backup.submit') }}</x-filament::button></div>
            </form>
            <p class="text-gray-500">{{ __('system.key_backup.not_api') }} <a class="underline" href="{{ $keyDocs }}" target="_blank" rel="noopener">{{ __('system.status.docs') }}</a></p>
        </div>
    </x-filament::section>
</x-filament-panels::page>
