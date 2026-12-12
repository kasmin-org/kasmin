{{--
    Package 22: the field "Choose people" (App\Filament\Support\PersonPicker). Behaviour: filament.person-picker-script.
    A search field opens a panel with buttons (not a list box: rows of several kinds – events, headings that choose a whole
    group, people, "show more"); arrow keys move between them, Escape closes, changes are announced (aria-live).
--}}
@php
    $id = $getId();
    $multiple = $isMultiple();
    $texts = trans('person_picker.js');
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        data-person-picker
        x-data="kasminPersonPicker({
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$getStatePath()}')") }},
            multiple: @js($multiple),
            events: @js($hasEvents()),
            disabled: @js($isDisabled()),
            known: @js($field->chosenRows()),
            texts: @js($texts),
        })"
        x-on:click.outside="close()"
        x-on:keydown.escape="if (open) { $event.stopPropagation(); close(true) }"
        class="relative"
        wire:ignore
    >
        <ul x-show="chosen().length > 0" x-cloak class="mb-2 flex max-h-48 flex-wrap gap-1 overflow-y-auto" aria-label="{{ $texts['chosen_list'] }}">
            <template x-for="id in chosen()" :key="id">
                <li class="inline-flex items-center gap-1 rounded-md bg-gray-100 py-0.5 pe-0.5 ps-2 text-sm text-gray-950 dark:bg-white/10 dark:text-white">
                    <span x-text="nameOf(id)"></span>
                    <span x-show="detailOf(id)" class="text-gray-600 dark:text-gray-300" x-text="detailOf(id)"></span>
                    <button type="button" x-show="! disabled" x-on:click="remove(id)" x-bind:aria-label="t('remove', { name: nameOf(id) })"
                        class="inline-flex size-7 items-center justify-center rounded text-gray-600 hover:bg-gray-200 focus-visible:outline-2 focus-visible:outline-primary-600 dark:text-gray-300 dark:hover:bg-white/10">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </li>
            </template>
        </ul>

        <x-filament::input.wrapper :disabled="$isDisabled()" :valid="! $errors->has($getStatePath())">
            <input
                x-ref="input"
                type="search"
                id="{{ $id }}"
                role="combobox"
                aria-haspopup="dialog"
                aria-controls="{{ $id }}-panel"
                x-bind:aria-expanded="open ? 'true' : 'false'"
                autocomplete="off"
                x-model="search"
                x-on:input.debounce.350ms="find()"
                x-on:focus="openPanel()"
                x-on:click="openPanel()"
                x-on:keydown.down.prevent="down()"
                @disabled($isDisabled())
                placeholder="{{ $texts['placeholder'] }}"
                class="fi-input block w-full border-none bg-transparent px-3 py-1.5 text-base text-gray-950 outline-none placeholder:text-gray-500 focus:ring-0 sm:text-sm dark:text-white dark:placeholder:text-gray-400"
            />
        </x-filament::input.wrapper>

        <div
            x-ref="panel"
            id="{{ $id }}-panel"
            role="dialog"
            aria-label="{{ $texts['panel'] }}"
            x-show="open"
            x-cloak
            x-on:keydown.down.prevent="move(1, $event.target)"
            x-on:keydown.up.prevent="move(-1, $event.target)"
            class="absolute inset-x-0 z-30 mt-1 max-h-[60vh] overflow-y-auto rounded-lg bg-white p-1 text-sm shadow-lg ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10"
        >
            <p x-show="loading" class="px-2 py-2 text-gray-600 dark:text-gray-300">{{ $texts['loading'] }}</p>

            {{-- Without a search: events, then groups kept by hand with their people. --}}
            <template x-if="mode === 'browse' && browse">
                <div>
                    <template x-if="events && browse.events.length > 0">
                        <section aria-labelledby="{{ $id }}-events" class="mb-2">
                            <h3 id="{{ $id }}-events" class="px-2 pb-1 pt-2 text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">{{ $texts['events'] }}</h3>
                            <ul>
                                <template x-for="event in browse.events" :key="'e' + event.id">
                                    <li>
                                        @include('filament.forms.person-picker-event')
                                    </li>
                                </template>
                            </ul>
                        </section>
                    </template>
                    <template x-for="group in browse.groups" :key="group.key">
                        <section x-bind:aria-label="group.name" class="mb-1">
                            <template x-if="multiple">
                                <button type="button" data-pick x-on:click="takeAll('group', group.key)" x-bind:aria-label="t('take_group', { count: group.count, name: group.name })"
                                    class="flex min-h-11 w-full items-center justify-between gap-2 rounded px-2 py-1 text-start font-semibold text-gray-950 hover:bg-gray-50 focus:bg-gray-100 focus:outline-none dark:text-white dark:hover:bg-white/5 dark:focus:bg-white/10">
                                    <span x-text="group.name"></span>
                                    <span class="text-xs font-normal text-gray-600 dark:text-gray-300" x-text="t('take_all', { count: group.count })"></span>
                                </button>
                            </template>
                            <template x-if="! multiple">
                                <h3 class="px-2 pb-1 pt-2 font-semibold text-gray-950 dark:text-white" x-text="group.name"></h3>
                            </template>
                            <ul>
                                <template x-for="person in group.people" :key="group.key + '-' + person.id">
                                    <li>
                                        @include('filament.forms.person-picker-person', ['search' => false])
                                    </li>
                                </template>
                            </ul>
                            <template x-if="group.people.length < group.count">
                                <button type="button" data-pick x-on:click="more(group)"
                                    class="flex min-h-11 w-full items-center rounded px-2 ps-8 text-start text-primary-700 underline hover:bg-gray-50 focus:bg-gray-100 focus:outline-none dark:text-primary-400 dark:hover:bg-white/5 dark:focus:bg-white/10"
                                    x-text="t('more', { count: moreCount(group) })"></button>
                            </template>
                        </section>
                    </template>
                    <p x-show="browse.groups.length === 0 && browse.events.length === 0" class="px-2 py-2 text-gray-600 dark:text-gray-300">{{ $texts['empty'] }}</p>
                </div>
            </template>

            {{-- While typing: a flat list, every person once. --}}
            <template x-if="mode === 'search'">
                <div>
                    <ul>
                        <template x-for="event in hits.events" :key="'s' + event.id">
                            <li>
                                @include('filament.forms.person-picker-event', ['prefix' => true])
                            </li>
                        </template>
                        <template x-for="person in hits.people" :key="'p' + person.id">
                            <li>
                                @include('filament.forms.person-picker-person', ['search' => true])
                            </li>
                        </template>
                    </ul>
                    <p x-show="hits.people.length + hits.events.length === 0" class="px-2 py-2 text-gray-600 dark:text-gray-300">{{ $texts['no_results'] }}</p>
                    <p x-show="hits.more" class="px-2 py-2 text-gray-600 dark:text-gray-300">{{ $texts['more_results'] }}</p>
                </div>
            </template>
        </div>

        <p class="sr-only" aria-live="polite" x-text="announce"></p>
    </div>
</x-dynamic-component>
