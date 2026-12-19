<x-filament-panels::page>
    <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:end">
        {{-- Feedback round 02e: searchable selects – typing filters, only existing entries can be chosen. --}}
        <x-combobox wire:model.live="list" :options="$lists" :current="$key" :label="__('lists.list')" />
        <x-combobox wire:model.live="role" :options="['' => __('reports.all_roles')] + $roleOptions" :current="$this->role" :label="__('reports.role')" />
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

    @if ($table === null)
        <x-filament::section :heading="$why !== null ? $lists[$key] : null"><p class="text-sm" data-why-not>{{ $why ?? __('lists.none') }}</p></x-filament::section>
    @else
        <x-filament::section :heading="$table->title.' ('.count($table->rows).')'" :description="$table->confidential ? __('lists.confidential_hint') : null">
            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem">
                @foreach (\App\Support\Lists\ListExport::FORMATS as $format)
                    <x-filament::button tag="a" target="_blank" size="sm" color="gray" icon="heroicon-o-arrow-down-tray"
                        :href="route('admin.lists.export', ['event' => $model->id, 'key' => $key, 'format' => $format, 'role' => $role ?: null, 'fields' => $chosenFields ?: null, ...($attendance['query'] ?? [])])">{{ strtoupper($format) }}</x-filament::button>
                @endforeach
                @if ($folder !== null && ! $folder['background'])
                    <x-filament::button tag="a" target="_blank" size="sm" color="warning" icon="heroicon-o-folder"
                        :href="route('admin.lists.folder', ['event' => $model->id])">{{ __('lists.folder') }}</x-filament::button>
                @endif
            </div>
            @if ($folder !== null && $folder['background'])
                {{-- 0.49: a larger camp is made in the background in blocks: start, how far it is, download --}}
                @livewire(\App\Livewire\EventFolderJob::class, ['event' => $model->id], key('event-folder-'.$model->id))
            @endif
            @if ($families !== [])
                <fieldset style="margin-bottom:1rem">
                    <legend class="text-sm font-medium">{{ \App\Support\People\Children::text('lists.remind_families') }}</legend>
                    @foreach ($families as $familyKey => $label)
                        <label class="text-sm" style="display:flex;gap:.5rem;align-items:center;padding:.3rem 0"><input type="checkbox" wire:model="selected" value="{{ $familyKey }}"> {{ $label }}</label>
                    @endforeach
                    <x-filament::button size="sm" icon="heroicon-o-envelope" wire:click="remind" wire:confirm="{{ \App\Support\People\Children::text('lists.remind_confirm') }}" style="margin-top:.5rem">{{ __('lists.remind') }}</x-filament::button>
                </fieldset>
            @endif
            <div style="overflow-x:auto" tabindex="0" role="region" aria-label="{{ $table->title }}">
                <table class="w-full text-sm" style="border-collapse:collapse">
                    <thead><tr>@foreach ($table->headers as $h)<th style="text-align:left;padding:.4rem .6rem;border-bottom:1px solid #9ca3af;white-space:nowrap">{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>
                    @forelse ($table->rows as $r => $row)
                        <tr>@foreach ($row as $c => $cell)<td style="padding:.4rem .6rem;border-bottom:1px solid #e5e7eb;vertical-align:top;white-space:pre-line;{{ $table->marked($r, $c) ? 'background:#fff2b3;color:#222;font-weight:600' : '' }}">{{ $cell }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ max(1, count($table->headers)) }}" style="padding:.6rem">{{ $table->emptyText() }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @foreach ($table->notes as $note)<p class="mt-2 text-sm" data-list-note>{{ $note }}</p>@endforeach
            @if ($table->marks !== [])<p class="mt-2 text-sm"><span style="background:#fff2b3;color:#222;padding:0 .3rem">{{ __('lists.changed') }}</span></p>@endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
