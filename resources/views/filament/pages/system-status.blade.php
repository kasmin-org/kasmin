@php
    $badge = fn ($s) => match ($s) { 'ok' => 'background:#dcf1dd;color:#14501c', 'warning' => 'background:#fdf0d5;color:#7a4b00', 'error' => 'background:#fde2e2;color:#8a1c1c', default => 'background:#e8eef6;color:#1f3b63' };
@endphp
<x-filament-panels::page>
    {{-- Every open notification, with its button and "Dismiss" / "Show again" for the person itself. --}}
    <x-filament::section :heading="__('system.notifications.title')" :description="__('system.notifications.intro')" id="system-notifications">
        <div class="divide-y divide-gray-200 dark:divide-white/10" data-status-notifications>
            @forelse ($notifications as $n)
                @php $isHidden = in_array($n->id, $dismissed, true); @endphp
                <div wire:key="status-sn-{{ $n->id }}" class="flex flex-wrap items-start justify-between gap-3 py-3" data-status-notification="{{ $n->key }}">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $n->text('title') }}@if ($isHidden) <span class="text-sm font-normal text-gray-600 dark:text-gray-300">({{ __('system.notifications.is_hidden') }})</span>@endif</p>
                        <p class="text-sm text-gray-600 dark:text-gray-300" style="white-space:pre-line">{{ $n->text('message') }}</p>
                        <div class="text-sm">@include('livewire.system-notification-links', ['notification' => $n])</div>
                    </div>
                    @if ($isHidden)
                        <x-filament::button size="sm" color="gray" wire:click="restoreNotification({{ $n->id }})" wire:loading.attr="disabled" data-status-restore>{{ __('system.notifications.restore') }}</x-filament::button>
                    @else
                        <x-filament::button size="sm" color="gray" wire:click="dismissNotification({{ $n->id }})" wire:loading.attr="disabled" data-status-dismiss>{{ __('system.notifications.dismiss') }}</x-filament::button>
                    @endif
                </div>
            @empty
                <p class="text-sm">{{ __('system.notifications.none') }}</p>
            @endforelse
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('system.status.checks')">
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($checks as $check)
                <div class="flex flex-wrap items-baseline justify-between gap-2 py-2">
                    <div>
                        <span class="font-medium">{{ $check['label'] }}</span>
                        @if ($check['detail'])<span class="text-sm text-gray-500"> – {{ $check['detail'] }}</span>@endif
                        @if (! empty($check['url']))<a class="text-sm underline" href="{{ $check['url'] }}" target="_blank" rel="noopener">{{ __('system.status.docs') }}</a>@endif
                        @if (! empty($check['page']))<a class="ml-1 text-sm underline" href="{{ $check['page']['url'] }}" data-check-page="{{ $check['key'] }}">{{ $check['page']['label'] }}</a>@endif
                        @if (! empty($check['forward']))
                            <details class="mt-1 text-sm" open data-hoster-text>
                                <summary class="cursor-pointer underline">{{ __('system.cron_budget.forward_show') }}</summary>
                                <textarea readonly rows="6" aria-label="{{ __('system.cron_budget.forward_show') }}" onclick="this.select()" class="kasmin-input" style="display:block;width:100%;margin-top:.4rem">{{ $check['forward'] }}</textarea>
                            </details>
                        @endif
                        @if ($check['key'] === 'cron' && \App\Support\System\CronCommands::needed())
                            {{-- The ready commands of this installation with a copy button. --}}
                            <details class="mt-1" id="cron" @if ($check['status'] !== 'ok') open @endif data-cron-check>
                                <summary class="cursor-pointer text-sm underline">{{ __('system.cron_commands.title') }}</summary>
                                <div class="mt-2"><x-cron-commands /></div>
                            </details>
                        @endif
                        @if (! empty($check['convert']))
                            <form method="post" action="{{ route('admin.system.tables') }}" class="mt-2" data-convert-tables>@csrf
                                <x-filament::button type="submit" color="danger" size="sm" onclick="return confirm(@js(__('system.engine.convert_hint')))">{{ __('system.engine.convert') }}</x-filament::button>
                                <span class="ml-2 text-xs text-gray-500">{{ __('system.engine.convert_hint') }}</span>
                            </form>
                        @endif
                        @if (! empty($check['overlaps']))
                            {{-- People with memberships at the same time, to be corrected by hand. --}}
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

    {{-- 0.48: the shared time budget of a call of the cron job and its measurement. --}}
    <x-filament::section :heading="__('system.cron_budget.title')" id="cron-budget">
        @php $mins = intdiv($cronBudget['interval'] ?? \App\Support\System\CronBudget::DEFAULT_INTERVAL, 60); @endphp
        <div class="space-y-2 text-sm" data-cron-budget>
            <p class="font-medium" data-cron-budget-source>{{ \App\Support\System\SystemStatus::budgetText($cronBudget) }}@if ($cronBudget['measured_at'] !== null) <span class="font-normal text-gray-500">({{ __('system.cron_budget.measured_at', ['date' => $cronBudget['measured_at']->isoFormat('LLL')]) }})</span>@endif</p>
            <p data-cron-caller>{{ __('system.cron_budget.caller_'.$cronBudget['caller']->value) }}</p>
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

    <x-filament::section :heading="__('system.phpinfo.title')" :description="__('system.phpinfo.intro')" collapsible collapsed>
        <div data-phpinfo x-data="{ shown: false }">
            <x-filament::button color="gray" x-on:click="shown = ! shown">{{ __('system.phpinfo.show') }}</x-filament::button>
            <a class="ml-3 text-sm underline" href="{{ route('admin.phpinfo') }}" target="_blank" rel="noopener">{{ __('system.phpinfo.new_tab') }}</a>
            <template x-if="shown">
                <iframe src="{{ route('admin.phpinfo') }}" title="phpinfo" style="width:100%;height:70vh;border:1px solid rgba(128,128,128,.3);border-radius:.5rem;margin-top:.75rem;background:#fff"></iframe>
            </template>
        </div>
    </x-filament::section>

    {{-- The mail of the installation: for direct delivery the same checks as on the page E-mail sending. --}}
    <x-filament::section :heading="__('system.dns.title')" :description="__('system.dns.intro')" id="mail-dns">
        @if ($mail === null)
            <p class="text-sm">{{ __('system.dns.none') }}</p>
        @else
            <x-mail-check.styles />
            <div class="mc space-y-3" data-mail-dns>
                <h3 class="font-semibold">{{ $mail['domain'] }} <span class="text-sm font-normal text-gray-500">({{ $mail['account'] }}, {{ __('admin.mail.delivery_'.($mail['direct'] ? 'direct' : 'provider')) }})</span></h3>
                @if ($mail['direct'])
                    @if ($mail['old'])<div wire:key="mail-check-start" wire:ignore x-data x-init="$wire.checkMail()"></div>@endif
                    <p class="mc-note" role="status" @if ($mail['report'] !== null) wire:loading wire:target="checkMail" @endif>{{ __('mail_check.checking') }}</p>
                    @if ($mail['report'] !== null)
                        <x-mail-check.list :report="$mail['report']" />
                        <x-mail-check.summary :report="$mail['report']" />
                        <div class="mc-foot">
                            <x-mail-check.button />
                            <span class="mc-note">{{ __('mail_check.checked_at', ['time' => \App\Support\LocalTime::local($mail['report']->allCheckedAt())?->isoFormat('LLL')]) }}</span>
                            <a class="underline" href="{{ \App\Filament\Resources\MailAccounts\MailAccountResource::getUrl('index') }}">{{ __('admin.mail.sending') }}</a>
                        </div>
                    @endif
                @else
                    <div class="mc-list">@foreach ($mail['results'] as $result)<x-mail-check.row :result="$result" :mode="null" />@endforeach</div>
                @endif
            </div>
        @endif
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
                        <p class="font-medium" style="color:var(--kasmin-warn)">{{ __('system.disclaimer.not_accepted') }}</p>
                        <label class="flex items-start gap-2"><input type="checkbox" name="disclaimer" value="1" required class="mt-1"> <span>{{ __('system.disclaimer.accept') }}</span></label>
                        <x-filament::button type="submit" size="sm">{{ __('system.disclaimer.confirm') }}</x-filament::button>
                    </form>
                @endif
            </div>
        </div>
    </x-filament::section>

</x-filament-panels::page>
