<x-filament-panels::page>
    <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:end">
        <label class="text-sm">{{ __('reports.event') }}<br>
            <select wire:model.live="event" class="rounded-lg border-gray-300 dark:bg-white/5" style="max-width:100%">
                @foreach ($events as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach
            </select>
        </label>
        <label class="text-sm">{{ __('lists.list') }}<br>
            <select wire:model.live="list" class="rounded-lg border-gray-300 dark:bg-white/5" style="max-width:100%">
                @foreach ($keys as $k)<option value="{{ $k }}">{{ __('lists.titles.'.$k) }}</option>@endforeach
            </select>
        </label>
        <label class="text-sm">{{ __('reports.role') }}<br>
            <select wire:model.live="role" class="rounded-lg border-gray-300 dark:bg-white/5" style="max-width:100%">
                <option value="">{{ __('reports.all_roles') }}</option>
                @foreach ($roleOptions as $roleKey => $roleName)<option value="{{ $roleKey }}">{{ $roleName }}</option>@endforeach
            </select>
        </label>
        @if ($attendance)
            {{-- The attendance list (V12): columns, one part per group, members not registered, empty rows. --}}
            <label class="text-sm" data-attendance-columns>{{ __('calendar.attendance.choose') }}<br>
                <select wire:model.live="columns" multiple size="{{ min(5, count($attendance['columns'])) }}" class="rounded-lg border-gray-300 dark:bg-white/5" style="max-width:100%;min-width:12rem" title="{{ __('calendar.attendance.choose_hint') }}">
                    @foreach ($attendance['columns'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
            @if ($attendance['groups'] !== [])
                <label class="text-sm" data-attendance-groups>{{ __('calendar.attendance.groups') }}<br>
                    <select wire:model.live="groups" multiple size="{{ min(5, count($attendance['groups'])) }}" class="rounded-lg border-gray-300 dark:bg-white/5" style="max-width:100%;min-width:12rem" title="{{ __('calendar.attendance.groups_hint') }}">
                        @foreach ($attendance['groups'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm" style="display:flex;gap:.4rem;align-items:center"><input type="checkbox" wire:model.live="members"> {{ __('calendar.attendance.members') }}</label>
            @endif
            <label class="text-sm">{{ __('calendar.attendance.blank') }}<br>
                <input type="number" min="0" max="{{ \App\Support\Lists\AttendanceList::MAX_BLANK }}" wire:model.live.debounce.500ms="blank" class="rounded-lg border-gray-300 dark:bg-white/5" style="width:6rem">
            </label>
        @endif
        @if ($fieldOptions !== [])
            <label class="text-sm" data-list-fields>{{ __('lists.custom_fields') }}<br>
                <select wire:model.live="fields" multiple size="{{ min(4, count($fieldOptions)) }}" class="rounded-lg border-gray-300 dark:bg-white/5" style="max-width:100%;min-width:12rem">
                    @foreach ($fieldOptions as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
        @endif
    </div>

    @if ($model && $table)
        <x-filament::section :heading="$table->title.' ('.count($table->rows).')'" :description="$table->confidential ? __('lists.confidential_hint') : null">
            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem">
                @foreach (\App\Support\Lists\ListExport::FORMATS as $format)
                    <x-filament::button tag="a" target="_blank" size="sm" color="gray" icon="heroicon-o-arrow-down-tray"
                        :href="route('admin.lists.export', ['event' => $model->id, 'key' => $key, 'format' => $format, 'role' => $role ?: null, 'fields' => $chosenFields ?: null, ...($attendance['query'] ?? [])])">{{ strtoupper($format) }}</x-filament::button>
                @endforeach
                @if ($safety)
                    @if (($folderUnavailable = \App\Support\Lists\CampFolder::unavailableReason()) === null)
                        <x-filament::button tag="a" target="_blank" size="sm" color="warning" icon="heroicon-o-folder"
                            :href="route('admin.lists.folder', ['event' => $model->id])">{{ __('lists.folder') }}</x-filament::button>
                    @else
                        {{-- 0.48: the camp folder needs 256 MB; where the server cannot give them, greyed out with the reason. --}}
                        <span class="inline-flex items-center gap-2" data-camp-folder-unavailable>
                            <x-filament::button size="sm" color="gray" icon="heroicon-o-folder" disabled :tooltip="$folderUnavailable" title="{{ $folderUnavailable }}" aria-describedby="camp-folder-why">{{ __('lists.folder') }}</x-filament::button>
                            <a id="camp-folder-why" class="text-sm underline" href="{{ \App\Support\Lists\CampFolder::docsUrl() }}" target="_blank" rel="noopener" title="{{ $folderUnavailable }}">{{ __('lists.folder_docs') }}</a>
                        </span>
                    @endif
                @endif
            </div>
            @if ($families !== [])
                <fieldset style="margin-bottom:1rem">
                    <legend class="text-sm font-medium">{{ __('lists.remind_families') }}</legend>
                    @foreach ($families as $familyKey => $label)
                        <label class="text-sm" style="display:flex;gap:.5rem;align-items:center;padding:.3rem 0"><input type="checkbox" wire:model="selected" value="{{ $familyKey }}"> {{ $label }}</label>
                    @endforeach
                    <x-filament::button size="sm" icon="heroicon-o-envelope" wire:click="remind" wire:confirm="{{ __('lists.remind_confirm') }}" style="margin-top:.5rem">{{ __('lists.remind') }}</x-filament::button>
                </fieldset>
            @endif
            <div style="overflow-x:auto">
                <table class="w-full text-sm" style="border-collapse:collapse">
                    <thead><tr>@foreach ($table->headers as $h)<th style="text-align:left;padding:.4rem .6rem;border-bottom:1px solid #9ca3af;white-space:nowrap">{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>
                    @forelse ($table->rows as $r => $row)
                        <tr>@foreach ($row as $c => $cell)<td style="padding:.4rem .6rem;border-bottom:1px solid #e5e7eb;vertical-align:top;white-space:pre-line;{{ $table->marked($r, $c) ? 'background:#fff2b3;color:#222;font-weight:600' : '' }}">{{ $cell }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ max(1, count($table->headers)) }}" style="padding:.6rem">{{ __('lists.empty') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($table->marks !== [])<p class="mt-2 text-sm"><span style="background:#fff2b3;color:#222;padding:0 .3rem">{{ __('lists.changed') }}</span></p>@endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
