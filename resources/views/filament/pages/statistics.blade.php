@php
    $day = fn (?string $d) => $d ? \Illuminate\Support\Carbon::parse($d)->isoFormat('ll') : '–';
    $money = fn (int $c) => \App\Models\Invoice::money($c);
    $grid = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:1rem';
    $max = max([1, ...array_values($ages)]);
@endphp
<x-filament-panels::page>
    <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:end">
        {{-- Feedback round 02e: searchable selects. --}}
        <x-combobox wire:model.live="event" :options="$events" :current="$this->event" :label="__('reports.event')" />
        <x-combobox wire:model.live="role" :options="['participants' => __('participant_roles.participants'), '' => __('reports.all_roles')] + $roleOptions" :current="$this->role" :label="__('reports.role')" />
    </div>

    @if ($model)
        <div style="{{ $grid }}">
            <x-filament::section :heading="__('reports.ages')">
                @forelse ($ages as $age => $count)
                    <div style="display:flex;align-items:center;gap:.5rem" class="text-sm">
                        <span style="width:2rem;flex:none;text-align:right">{{ $age }}</span>
                        <span style="display:inline-block;height:.9rem;border-radius:4px;background:#1da029;width:{{ max(4, (int) round($count / $max * 80)) }}%" aria-hidden="true"></span>
                        <span>{{ $count }}</span>
                    </div>
                @empty
                    <p class="text-sm">–</p>
                @endforelse
            </x-filament::section>

            <x-filament::section :heading="__('reports.age_groups')">
                <label class="text-sm">{{ __('reports.group_count') }}
                    <select wire:model.live="groups" class="kasmin-input">@foreach ([2, 3, 4, 5] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select>
                </label>
                @if ($mayExport && $ageGroups !== [])
                    {{-- Export of the members of the groups: choose the fields, then the format. --}}
                    <details class="kasmin-export text-sm" style="display:inline-block;vertical-align:middle;margin-left:.5rem;max-width:100%" data-age-group-export wire:key="export-{{ $model->id }}-{{ $groups }}-{{ $role }}">
                        <summary style="display:inline-flex;align-items:center;gap:.35rem;cursor:pointer;list-style:none;border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.35rem .7rem;font-weight:600">{{ __('reports.export') }}</summary>
                        <form method="get" action="{{ route('admin.reports.age-groups', ['event' => $model->id, 'format' => 'xlsx']) }}" target="_blank" class="kasmin-export-panel" style="margin-top:.5rem;max-width:22rem;padding:.8rem;border:1px solid rgba(128,128,128,.45);border-radius:.5rem">
                            <input type="hidden" name="groups" value="{{ $groups }}">
                            @if ($role !== '')<input type="hidden" name="role" value="{{ $role }}">@endif
                            <p class="font-medium" style="margin-bottom:.35rem">{{ __('reports.export_fields') }}</p>
                            @foreach ($exportFields as $field)
                                <label style="display:flex;align-items:center;gap:.5rem;padding:.2rem 0"><input type="checkbox" name="fields[]" value="{{ $field }}" checked> {{ __('reports.fields.'.$field) }}</label>
                            @endforeach
                            <p class="font-medium" style="margin:.6rem 0 .35rem">{{ __('reports.export_as') }}</p>
                            <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                                @foreach (['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'] as $format => $label)
                                    <button type="submit" formaction="{{ route('admin.reports.age-groups', ['event' => $model->id, 'format' => $format]) }}" data-export-format="{{ $format }}" style="border:1px solid #187f22;color:#0e5216;background:#f1f8f2;border-radius:.5rem;padding:.4rem .8rem;font-weight:600">{{ $label }}</button>
                                @endforeach
                            </div>
                            <p class="text-gray-500" style="margin-top:.5rem;font-size:.75rem">{{ __('reports.export_note') }}</p>
                        </form>
                    </details>
                @endif
                @foreach ($ageGroups as $i => $g)
                    <details class="mt-2 text-sm">
                        <summary><strong>{{ __('reports.group') }} {{ $i + 1 }}</strong>: {{ $g['size'] }} · {{ __('reports.age') }} {{ $g['min_age'] }}–{{ $g['max_age'] }} · {{ __('reports.born') }} {{ $day($g['from']) }} – {{ $day($g['to']) }}</summary>
                        <p>{{ implode(', ', $g['names']) }}</p>
                    </details>
                @endforeach
            </x-filament::section>

            @if ($costs)
                <x-filament::section :heading="__('reports.costs')">
                    <table class="w-full text-sm" data-costs>
                        <tr><td class="py-1 pe-4">{{ __('reports.income') }}</td><td class="py-1 ps-4" style="text-align:right">{{ $money($costs['income']) }}</td></tr>
                        <tr><td class="text-gray-500">{{ __('reports.of_which_open') }}</td><td style="text-align:right" class="text-gray-500">{{ $money($costs['open']) }}</td></tr>
                        <tr><td class="text-gray-500">{{ __('reports.discounts_given') }}</td><td style="text-align:right" class="text-gray-500">{{ $money($costs['discounts']) }}</td></tr>
                        @if ($costs['costs'] !== null)
                            <tr><td class="py-1 pe-4">{{ __('reports.costs_booked') }}</td><td class="py-1 ps-4" style="text-align:right">{{ $money($costs['costs']) }}</td></tr>
                            @foreach ($costs['costs_by_account'] as $account => $cents)
                                <tr><td class="py-1 pe-4 text-gray-500">– {{ $account }}</td><td class="py-1 ps-4 text-gray-500" style="text-align:right">{{ $money($cents) }}</td></tr>
                            @endforeach
                            <tr><td class="py-1 pe-4"><strong>{{ __('reports.result') }}</strong></td><td class="py-1 ps-4" style="text-align:right"><strong @if ($costs['result'] < 0) style="color:var(--kasmin-bad)" @endif>{{ $money((int) $costs['result']) }}</strong></td></tr>
                            <tr><td class="py-1 pe-4">{{ __('reports.cost_per_participant', ['count' => $costs['participants']]) }}</td><td class="py-1 ps-4" style="text-align:right">{{ $costs['per_participant'] !== null ? $money($costs['per_participant']) : '–' }}</td></tr>
                        @endif
                    </table>
                    @if ($costs['costs'] === null)
                        <p class="mt-2 text-xs text-gray-500">{{ __('reports.costs_without_accounting') }}</p>
                    @elseif ($costs['costs'] === 0)
                        <p class="mt-2 text-xs text-gray-500">{{ __('reports.no_costs') }}</p>
                    @endif
                    @if (($costs['deferred'] ?? 0) !== 0)
                        <p class="mt-2 text-xs text-gray-500" data-deferred>{{ __('reports.costs_deferred', ['amount' => $money($costs['deferred'])]) }}</p>
                    @endif
                </x-filament::section>
            @endif

            @if ($discounts)
                <x-filament::section :heading="__('reports.discounts')">
                    <ul class="text-sm">
                        @foreach ($discounts['sibling'] as $position => $d)
                            <li>{{ __('reports.sibling_position', ['position' => $position]) }}: {{ $d['count'] }} × ({{ $money($d['cents']) }})</li>
                        @endforeach
                        @if ($discounts['sibling'] === [] && \App\Support\People\Children::used())<li>{{ __('reports.no_sibling') }}</li>@endif
                        <li>{{ __('event_memberships.member_discount') }}: {{ $discounts['member']['count'] }} × ({{ $money($discounts['member']['cents']) }})</li>
                    </ul>
                </x-filament::section>
            @endif
        </div>
    @endif

    <x-filament::section :heading="__('reports.years')">
        <div style="overflow-x:auto">
            <table class="w-full text-sm">
                <thead><tr style="text-align:left"><th class="py-1 pe-4">{{ __('reports.series') }}</th><th class="py-1 pe-4">{{ __('reports.event') }}</th><th class="py-1 ps-4" style="text-align:right">{{ __('reports.participants') }}</th><th class="py-1 ps-4" style="text-align:right">{{ __('reports.returning') }}
                    {{-- Explains the word on hover (and on focus or tap, as a phone has no hover). Not a link, not a button. --}}
                    <span class="kasmin-hint" tabindex="0" role="note" data-hint="returning" aria-label="{{ __('reports.returning_hint') }}">?<span class="kasmin-hint-text" aria-hidden="true">{{ __('reports.returning_hint') }}</span></span></th><th class="py-1 ps-4" style="text-align:right">{{ __('reports.new') }}</th></tr></thead>
                <tbody>
                @forelse ($years as $y)
                    <tr class="border-t border-gray-200 dark:border-white/10"><td class="py-1 pe-4">{{ $y['series'] }}</td><td class="py-1 pe-4">{{ $y['title'] }}</td><td class="py-1 ps-4" style="text-align:right">{{ $y['participants'] }}</td><td class="py-1 ps-4" style="text-align:right">{{ $y['returning'] }}</td><td class="py-1 ps-4" style="text-align:right">{{ $y['new'] }}</td></tr>
                @empty
                    <tr><td colspan="5">–</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
    @if ($members !== null)
        {{-- Members on a day or in a period; who is a member only for the duration of an event has rows of its own. --}}
        <x-filament::section :heading="__('reports.members')" :description="__('reports.members_hint')">
            <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:end" class="text-sm">
                <div><label for="members-on">{{ __('reports.members_on') }}</label><x-admin-date wire:ignore id="members-on" :name="__('reports.members_on')" state="$wire.entangle('membersOn', true)" :message="\App\Support\Input\DateText::message()" /></div>
                <div><label for="members-until">{{ __('reports.members_until') }}</label><x-admin-date wire:ignore id="members-until" :name="__('reports.members_until')" state="$wire.entangle('membersUntil', true)" :message="\App\Support\Input\DateText::message()" /></div>
                <div><label for="members-year">{{ __('reports.members_year') }}</label>
                    <x-filament::input.wrapper><x-filament::input.select id="members-year" x-on:change="$wire.membersInYear($event.target.value); $event.target.value = ''">
                        <option value="">–</option>
                        @foreach ($memberYears as $year)<option value="{{ $year }}">{{ $year }}</option>@endforeach
                    </x-filament::input.select></x-filament::input.wrapper>
                </div>
            </div>
            <table class="mt-2 w-full text-sm" data-members>
                @foreach ($members['types'] as $t)
                    <tr class="border-t border-gray-200 dark:border-white/10"><td class="py-1 pe-4">{{ $t['type'] }}@if ($t['for_event']) <span class="text-gray-500">({{ __('event_memberships.for_an_event') }})</span>@endif</td><td class="py-1 ps-4" style="text-align:right">{{ $t['count'] }}</td></tr>
                @endforeach
                <tr class="border-t border-gray-200 dark:border-white/10"><td class="py-1 pe-4"><strong>{{ __('reports.members_total') }}</strong></td><td class="py-1 ps-4" style="text-align:right"><strong>{{ $members['total'] }}</strong></td></tr>
                @if ($members['event_only'] > 0)
                    <tr><td class="py-1 pe-4">{{ __('reports.members_event_only') }}</td><td class="py-1 ps-4" style="text-align:right">{{ $members['event_only'] }}</td></tr>
                @endif
            </table>
        </x-filament::section>
    @endif
    <style>
        details.kasmin-export[open]{display:block;margin-left:0;margin-top:.5rem}
        .kasmin-hint{position:relative;display:inline-flex;align-items:center;justify-content:center;width:1.15rem;height:1.15rem;border-radius:999px;border:1px solid currentColor;font-size:.75rem;font-weight:600;cursor:help;opacity:.75;vertical-align:middle;user-select:none}
        .kasmin-hint-text{display:none;position:absolute;right:0;top:1.5rem;z-index:20;width:min(20rem,75vw);padding:.6rem .75rem;border-radius:.5rem;background:#1f2937;color:#fff;font-weight:400;font-size:.8rem;line-height:1.35;text-align:left;white-space:normal;box-shadow:0 4px 12px rgba(0,0,0,.25)}
        .kasmin-hint:hover .kasmin-hint-text,.kasmin-hint:focus .kasmin-hint-text{display:block}
        .kasmin-hint:focus{outline:3px solid var(--kasmin-focus);outline-offset:2px}
    </style>
</x-filament-panels::page>
