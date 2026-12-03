@php
    $badge = fn ($s) => match ($s) { 'ok' => 'background:#dcf1dd;color:#14501c', 'warning' => 'background:#fdf0d5;color:#7a4b00', 'error' => 'background:#fde2e2;color:#8a1c1c', default => 'background:#e8eef6;color:#1f3b63' };
@endphp
<x-filament-panels::page>
    <x-filament::section :heading="__('system.status.checks')">
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($checks as $check)
                <div class="flex flex-wrap items-baseline justify-between gap-2 py-2">
                    <div>
                        <span class="font-medium">{{ $check['label'] }}</span>
                        @if ($check['detail'])<span class="text-sm text-gray-500"> – {{ $check['detail'] }}</span>@endif
                        @if (! empty($check['url']))<a class="text-sm underline" href="{{ $check['url'] }}" target="_blank" rel="noopener">{{ __('system.status.docs') }}</a>@endif
                        @if (! empty($check['forward']))
                            <details class="mt-1 text-sm" open data-hoster-text>
                                <summary class="cursor-pointer underline">{{ __('system.cron_budget.forward_show') }}</summary>
                                <textarea readonly rows="6" aria-label="{{ __('system.cron_budget.forward_show') }}" onclick="this.select()" style="display:block;width:100%;margin-top:.4rem;border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.5rem .75rem;background:transparent">{{ $check['forward'] }}</textarea>
                            </details>
                        @endif
                        @if (! empty($check['convert']))
                            <form method="post" action="{{ route('admin.system.tables') }}" class="mt-2" data-convert-tables>@csrf
                                <x-filament::button type="submit" color="danger" size="sm" onclick="return confirm(@js(__('system.engine.convert_hint')))">{{ __('system.engine.convert') }}</x-filament::button>
                                <span class="ml-2 text-xs text-gray-500">{{ __('system.engine.convert_hint') }}</span>
                            </form>
                        @endif
                        @if (! empty($check['overlaps']))
                            {{-- 02b: people with memberships at the same time, to be corrected by hand. --}}
                            <details class="mt-1 text-sm" open data-membership-overlaps>
                                <summary class="cursor-pointer underline">{{ __('memberships.overlaps.show') }}</summary>
                                <ul class="mt-2 space-y-2">
                                    @foreach ($check['overlaps'] as $found)
                                        <li style="border-top:1px solid rgba(128,128,128,.2);padding-top:.4rem">
                                            <a class="font-medium underline" href="{{ $found['url'] }}">{{ $found['person']->fullName() }}</a>
                                            <ul class="list-disc pl-5">
                                                @foreach ($found['memberships'] as $membership)
                                                    <li style="overflow-wrap:anywhere">{{ \App\Support\People\MembershipOverlaps::describe($membership) }}</li>
                                                @endforeach
                                            </ul>
                                        </li>
                                    @endforeach
                                </ul>
                                <p class="mt-2 text-gray-500">{{ __('memberships.overlaps.how') }}</p>
                            </details>
                        @endif
                        @if (! empty($check['items']))
                            <details class="mt-1 text-sm" data-requirements>
                                <summary class="cursor-pointer underline">{{ __('system.requirements.show') }}</summary>
                                <table class="mt-2" style="border-collapse:collapse">
                                    @foreach ($check['items'] as $item)
                                        <tr style="border-top:1px solid rgba(128,128,128,.2)">
                                            <td style="padding:.25rem .75rem .25rem 0;white-space:nowrap;color:{{ $item['ok'] ? '#15803d' : ($item['required'] ? '#b91c1c' : '#b45309') }};font-weight:600">{{ $item['ok'] ? '✓' : '✗' }}</td>
                                            <td style="padding:.25rem .75rem .25rem 0;font-family:ui-monospace,monospace;white-space:nowrap">{{ $item['name'] }}</td>
                                            <td style="padding:.25rem 0;overflow-wrap:anywhere">{{ $item['purpose'] }}@if (! $item['required']) <span class="text-gray-500">({{ __('system.requirements.recommended') }})</span>@endif</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </details>
                        @endif
                    </div>
                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold" style="{{ $badge($check['status']) }}">{{ __('system.status.levels.'.$check['status']) }}</span>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    {{-- 0.48: the shared time budget of a call of the cron job and its measurement (review 0.45 / 13B). --}}
    <x-filament::section :heading="__('system.cron_budget.title')" id="cron-budget">
        @php $mins = intdiv($cronBudget['interval'] ?? \App\Support\System\CronBudget::DEFAULT_INTERVAL, 60); @endphp
        <div class="space-y-2 text-sm" data-cron-budget>
            <p class="font-medium" data-cron-budget-source>{{ \App\Support\System\SystemStatus::budgetText($cronBudget) }}@if ($cronBudget['measured_at'] !== null) <span class="font-normal text-gray-500">({{ __('system.cron_budget.measured_at', ['date' => $cronBudget['measured_at']->isoFormat('LLL')]) }})</span>@endif</p>
            <p>{{ $cronBudget['interval'] !== null ? __('system.cron_budget.interval', ['minutes' => $mins, 'cap' => $cronBudget['cap']]) : __('system.cron_budget.interval_unknown', ['cap' => $cronBudget['cap']]) }}</p>
            <p>{{ __('system.cron_budget.max_execution_time', ['value' => $cronBudget['max_execution_time'] === null ? '–' : ($cronBudget['max_execution_time'] === 0 ? __('system.cron_budget.unlimited') : $cronBudget['max_execution_time'].' s')]) }}
                · {{ __('system.cron_budget.mode_'.($cronBudget['mode'] ?? 'unknown')) }}</p>
            @if ($cronBudget['history'] !== [])
                <details data-cron-history>
                    <summary class="cursor-pointer underline">{{ __('system.cron_budget.history') }}</summary>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($cronBudget['history'] as $m)
                            <li>{{ __($m['stopped'] ? 'system.cron_budget.history_stopped' : 'system.cron_budget.history_reached', ['date' => $m['at']->isoFormat('LLL'), 'seconds' => $m['seconds']]) }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
            @if ($cronBudget['request'] !== null)
                <p class="rounded-lg p-2" style="background:#e8eef6;color:#1f3b63" data-cron-pending>{{ __('system.cron_budget.pending_'.$cronBudget['request']) }}</p>
            @endif
            <div class="flex flex-wrap items-center gap-3">
                <x-filament::button size="sm" color="gray" wire:click="measureCron" wire:loading.attr="disabled" data-cron-measure>{{ __('system.cron_budget.measure') }}</x-filament::button>
                <span class="text-gray-500">{{ __('system.cron_budget.measure_hint') }}</span>
                <a class="underline" href="{{ $cronDocs }}" target="_blank" rel="noopener">{{ __('system.status.docs') }}</a>
            </div>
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
                <form method="post" action="{{ route('admin.system.key.code') }}" data-key-code>@csrf
                    <p class="mb-2">{{ __('system.key_backup.mail_hint') }}</p>
                    <x-filament::button type="submit" color="gray" size="sm">{{ __('system.key_backup.send_code') }}</x-filament::button>
                </form>
            @endif
            <form method="post" action="{{ route('admin.system.key') }}" style="display:grid;gap:.6rem;max-width:30rem" x-data="{ how: @js((string) old('how', 'file')) }" data-key-form>@csrf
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

    <x-filament::section :heading="__('system.phpinfo.title')" :description="__('system.phpinfo.intro')" collapsible collapsed>
        <div data-phpinfo x-data="{ shown: false }">
            <x-filament::button color="gray" x-on:click="shown = ! shown">{{ __('system.phpinfo.show') }}</x-filament::button>
            <a class="ml-3 text-sm underline" href="{{ route('admin.phpinfo') }}" target="_blank" rel="noopener">{{ __('system.phpinfo.new_tab') }}</a>
            <template x-if="shown">
                <iframe src="{{ route('admin.phpinfo') }}" title="phpinfo" style="width:100%;height:70vh;border:1px solid rgba(128,128,128,.3);border-radius:.5rem;margin-top:.75rem;background:#fff"></iframe>
            </template>
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('system.dns.title')" :description="__('system.dns.intro')">
        @forelse ($dns as $row)
            <h3 class="mt-2 font-semibold">{{ $row['domain'] }} <span class="text-sm font-normal text-gray-500">({{ $row['account'] }}{{ $row['direct'] ? ', '.__('system.dns.direct') : '' }})</span></h3>
            @foreach ($row['checks'] as $c)
                <div class="flex flex-wrap items-start justify-between gap-2 border-b border-gray-100 py-2 dark:border-white/10">
                    <div class="min-w-0">
                        <span class="font-medium">{{ $c['record'] }}</span>
                        @if ($c['found'])<code class="block break-all text-xs text-gray-500">{{ $c['found'] }}</code>@endif
                        @if ($c['detail'])<p class="text-sm">{{ $c['detail'] }}</p>@endif
                        @if ($c['suggestion'])<p class="text-sm">{{ __('system.dns.suggestion') }}</p><code class="block break-all rounded bg-gray-100 p-2 text-xs dark:bg-white/5">{{ $c['suggestion'] }}</code>@endif
                    </div>
                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold" style="{{ $badge($c['status']) }}">{{ __('system.status.levels.'.$c['status']) }}</span>
                </div>
            @endforeach
        @empty
            <p class="text-sm">{{ __('system.dns.none') }}</p>
        @endforelse
    </x-filament::section>

    <x-filament::section :heading="__('system.about.title')" data-about>
        <div class="space-y-3 text-sm">
            <p>{{ __('system.about.positioning') }}</p>
            <p><span class="font-medium">{{ __('system.about.version') }}:</span> Kasmin {{ config('kasmin.version') }} ·
                <span class="font-medium">{{ __('system.about.licence') }}:</span> <a class="underline" href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener">GNU AGPL-3.0</a> ·
                <a class="underline" href="https://github.com/kasmin-org/kasmin" target="_blank" rel="noopener">{{ __('system.about.source') }}</a> ·
                <a class="underline" href="{{ $aboutDocs }}" target="_blank" rel="noopener">{{ __('system.about.docs') }}</a></p>
            <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10" data-disclaimer>
                <h3 class="mb-1 font-semibold">{{ __('system.disclaimer.title') }}</h3>
                <p>{{ \App\Support\System\Disclaimer::text() }}</p>
                @if ($disclaimer !== null)
                    <p class="mt-2 text-gray-500" data-disclaimer-accepted>{{ __('system.disclaimer.accepted', ['date' => $disclaimer['at']->isoFormat('LL'), 'name' => $disclaimer['name'], 'via' => __('system.disclaimer.via.'.$disclaimer['via'])]) }}</p>
                @else
                    <form method="post" action="{{ route('admin.system.disclaimer') }}" class="mt-3 space-y-2" data-disclaimer-form>@csrf
                        <p class="font-medium" style="color:#7a4b00">{{ __('system.disclaimer.not_accepted') }}</p>
                        <label class="flex items-start gap-2"><input type="checkbox" name="disclaimer" value="1" required class="mt-1"> <span>{{ __('system.disclaimer.accept') }}</span></label>
                        <x-filament::button type="submit" size="sm">{{ __('system.disclaimer.confirm') }}</x-filament::button>
                    </form>
                @endif
            </div>
        </div>
    </x-filament::section>

</x-filament-panels::page>
