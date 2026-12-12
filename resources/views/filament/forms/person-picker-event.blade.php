{{-- Package 22: one event in the field "Choose people" (inside x-for, `event`): the row takes all participants, the arrow shows statuses and groups. --}}
<div class="flex items-stretch gap-1">
    <button type="button" data-pick x-on:click="takeAll('event', event.id)"
        class="flex min-h-11 min-w-0 flex-1 flex-wrap items-center gap-x-2 rounded px-2 py-1 text-start text-gray-950 hover:bg-gray-50 focus:bg-gray-100 focus:outline-none dark:text-white dark:hover:bg-white/5 dark:focus:bg-white/10">
        @if ($prefix ?? false)
            <span class="text-gray-600 dark:text-gray-300">{{ __('person_picker.js.event_prefix') }}</span>
        @endif
        <span class="font-medium" x-text="event.title"></span>
        <span class="text-gray-600 dark:text-gray-300" x-text="'· ' + event.participants + (event.date ? ' · ' + event.date : '')"></span>
    </button>
    <button type="button" data-pick x-on:click="expand(event)" x-bind:aria-expanded="expanded[event.id] ? 'true' : 'false'" x-bind:aria-label="t('parts', { name: event.title })"
        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded text-gray-600 hover:bg-gray-50 focus:bg-gray-100 focus:outline-none dark:text-gray-300 dark:hover:bg-white/5 dark:focus:bg-white/10">
        <span aria-hidden="true" x-text="expanded[event.id] ? '▾' : '▸'"></span>
    </button>
</div>
<template x-if="expanded[event.id] && parts[event.id]">
    <div class="mb-1 ms-4 border-s border-gray-200 ps-2 dark:border-white/10">
        <template x-if="parts[event.id].statuses.length > 0">
            <div>
                <p class="px-2 pt-1 text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('person_picker.js.statuses') }}</p>
                <template x-for="status in parts[event.id].statuses" :key="status.key">
                    <button type="button" data-pick x-on:click="takeAll('status', status.key)"
                        class="flex min-h-11 w-full items-center gap-2 rounded px-2 text-start text-gray-950 hover:bg-gray-50 focus:bg-gray-100 focus:outline-none dark:text-white dark:hover:bg-white/5 dark:focus:bg-white/10">
                        <span x-text="status.name"></span><span class="text-gray-600 dark:text-gray-300" x-text="'· ' + status.count"></span>
                    </button>
                </template>
            </div>
        </template>
        <template x-if="parts[event.id].groups.length > 0">
            <div>
                <p class="px-2 pt-1 text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('person_picker.js.event_groups') }}</p>
                <template x-for="group in parts[event.id].groups" :key="group.key">
                    <button type="button" data-pick x-on:click="takeAll('event_group', group.key)"
                        class="flex min-h-11 w-full items-center gap-2 rounded px-2 text-start text-gray-950 hover:bg-gray-50 focus:bg-gray-100 focus:outline-none dark:text-white dark:hover:bg-white/5 dark:focus:bg-white/10">
                        <span x-text="group.name"></span><span class="text-gray-600 dark:text-gray-300" x-text="'· ' + group.count"></span>
                    </button>
                </template>
            </div>
        </template>
        <p x-show="parts[event.id].statuses.length + parts[event.id].groups.length === 0" class="px-2 py-1 text-gray-600 dark:text-gray-300">{{ __('person_picker.js.empty') }}</p>
    </div>
</template>
