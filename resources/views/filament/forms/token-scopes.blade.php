{{--
    The scopes of an API token as a grid – areas in rows, read / write / admin in columns (TokenScopes). The state is the list
    of single scopes, as stored. Writing ticks reading, admin ticks both; unticking a column removes the ones to its right.
    "Global / everything" and the box of an area never set the protected scopes (health data, SEPA): only their own tick does.
--}}
@php
    $grid = \App\Support\Api\TokenScopes::grid();
    $columns = \App\Support\Api\TokenScopes::COLUMNS;
    $mcpPath = preg_replace('/scopes$/', 'mcp', $getStatePath());
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div data-token-scopes x-data="{
        state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$getStatePath()}')") }},
        areas: @js($grid), columns: @js($columns), order: @js(\App\Models\ApiToken::SCOPES), protected: @js(\App\Support\Api\TokenScopes::PROTECTED),
        presets: @js(\App\Support\Api\TokenScopes::PRESETS), mcpPresets: @js(\App\Support\Api\TokenScopes::MCP_PRESETS), mcpAllowed: @js(\App\Support\Settings::get('ai_processing') !== 'none'), open: {},
        list() { return Array.isArray(this.state) ? this.state : []; },
        has(s) { return this.list().includes(s); },
        write(add, remove) {
            const now = new Set(this.list());
            remove.forEach((s) => now.delete(s));
            add.forEach((s) => now.add(s));
            this.state = this.order.filter((s) => now.has(s));
        },
        upTo(area, column) { return this.columns.slice(0, this.columns.indexOf(column) + 1).flatMap((c) => area.columns[c]); },
        from(area, column) { return this.columns.slice(this.columns.indexOf(column)).flatMap((c) => area.columns[c]); },
        status(scopes) {
            const n = scopes.filter((s) => this.has(s)).length;
            return scopes.length === 0 ? 'none' : (n === 0 ? 'off' : (n === scopes.length ? 'on' : 'part'));
        },
        cell(area, column, on) { on ? this.write(this.upTo(area, column), []) : this.write([], this.from(area, column)); },
        areaScopes(area) { return this.columns.flatMap((c) => area.columns[c]).filter((s) => area.key === 'health' || ! this.protected.includes(s)); },
        whole(area, on) { on ? this.write(this.areaScopes(area), []) : this.write([], this.columns.flatMap((c) => area.columns[c])); },
        globalScopes(column) { return this.areas.filter((a) => a.key !== 'health').flatMap((a) => this.upTo(a, column)).filter((s) => ! this.protected.includes(s)); },
        globalColumn(column) { return this.areas.filter((a) => a.key !== 'health').flatMap((a) => a.columns[column]).filter((s) => ! this.protected.includes(s)); },
        global(column, on) { on ? this.write(this.globalScopes(column), []) : this.write([], this.areas.filter((a) => a.key !== 'health').flatMap((a) => this.from(a, column))); },
        single(area, scope, on) {
            if (on) { this.write([scope, ...(area.columns.read.includes(scope) ? [] : area.columns.read)], []); return; }
            this.write([], area.columns.read.includes(scope) ? this.from(area, 'read') : [scope]);
        },
        preset(key) { this.state = this.order.filter((s) => this.presets[key].includes(s)); $wire.set(@js($mcpPath), this.mcpAllowed && this.mcpPresets.includes(key)); },
        mark(el, status) { el.checked = status === 'on'; el.indeterminate = status === 'part'; },
    }">
        <div class="mb-3">
            <p class="text-sm font-medium">{{ __('api.grid.presets') }}</p>
            <div class="mt-1 flex flex-wrap gap-2">
                @foreach (\App\Support\Api\TokenScopes::PRESETS as $key => $scopes)
                    <button type="button" x-on:click="preset(@js($key))" data-token-preset="{{ $key }}" title="{{ __('api.grid.preset_hint.'.$key) }}"
                            class="rounded-lg border border-gray-300 px-3 py-1 text-sm hover:bg-gray-50 dark:border-white/20 dark:hover:bg-white/5">{{ __('api.grid.preset.'.$key) }}</button>
                @endforeach
            </div>
        </div>
        <p class="mb-2 text-sm text-gray-600 dark:text-gray-400">{{ __('api.grid.hint') }}</p>
        <div class="overflow-x-auto" style="padding-inline:2px">
            <table class="w-full text-sm" style="border-collapse:collapse">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-white/10">
                        <th class="py-2 pe-2 text-start font-medium">{{ __('api.grid.area') }}</th>
                        @foreach ($columns as $column)
                            <th class="px-1 py-2 text-center text-xs font-medium sm:text-sm" style="width:clamp(2.75rem,12vw,4.25rem)">{{ __('api.grid.columns.'.$column) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-b border-gray-200 dark:border-white/10" data-token-area="global">
                        <td class="py-2 pe-2"><span class="font-medium">{{ __('api.grid.global') }}</span>
                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('api.grid.global_hint') }}</span></td>
                        @foreach ($columns as $column)
                            <td class="px-1 py-2 text-center">
                                <input type="checkbox" class="fi-checkbox-input" aria-label="{{ __('api.grid.global') }}: {{ __('api.grid.columns.'.$column) }}" data-token-global="{{ $column }}"
                                       x-effect="mark($el, status(globalColumn(@js($column))))" x-on:change="global(@js($column), $event.target.checked)">
                            </td>
                        @endforeach
                    </tr>
                </tbody>
                {{-- One body per area: its row, then its single scopes over the whole width (readable on the phone). --}}
                <template x-for="area in areas" :key="area.key">
                    <tbody class="border-b border-gray-200 dark:border-white/10" :data-token-area="area.key">
                        <tr class="align-top">
                            <td class="py-2 pe-2">
                                <label class="flex items-center gap-2 font-medium">
                                    <input type="checkbox" class="fi-checkbox-input shrink-0" :aria-label="@js(__('api.grid.all_of_area', ['area' => '__AREA__'])).replace('__AREA__', area.label)"
                                           x-effect="mark($el, status(areaScopes(area)))" x-on:change="whole(area, $event.target.checked)">
                                    <span x-text="area.label" style="hyphens:auto"></span>
                                </label>
                                <button type="button" class="mt-1 text-start text-xs underline" x-on:click="open[area.key] = ! open[area.key]" :aria-expanded="open[area.key] ? 'true' : 'false'"
                                        x-text="open[area.key] ? @js(__('api.grid.hide')) : @js(__('api.grid.details'))"></button>
                                <p x-show="area.warning" x-text="area.warning" class="mt-1 text-xs text-amber-700 dark:text-amber-400"></p>
                            </td>
                            <template x-for="column in columns" :key="column">
                                <td class="px-1 py-2 text-center">
                                    <template x-if="area.columns[column].length > 0">
                                        <input type="checkbox" class="fi-checkbox-input" :aria-label="area.label + ': ' + @js(collect($columns)->mapWithKeys(fn ($c) => [$c => __('api.grid.columns.'.$c)]))[column]"
                                               x-effect="mark($el, status(area.columns[column]))" x-on:change="cell(area, column, $event.target.checked)">
                                    </template>
                                    <template x-if="area.columns[column].length === 0"><span class="text-gray-400" aria-hidden="true">–</span></template>
                                </td>
                            </template>
                        </tr>
                        <tr x-show="open[area.key]" x-cloak>
                            <td colspan="4" class="pb-2">
                                <ul class="space-y-1 ps-6">
                                    <template x-for="s in area.scopes" :key="s.scope">
                                        <li><label class="flex items-start gap-2">
                                            <input type="checkbox" class="fi-checkbox-input mt-0.5" :checked="has(s.scope)" x-on:change="single(area, s.scope, $event.target.checked)" :data-token-scope="s.scope">
                                            <span><code x-text="s.scope"></code> – <span x-text="s.help"></span><span x-show="s.protected" class="text-amber-700 dark:text-amber-400"> ⚠</span></span>
                                        </label></li>
                                    </template>
                                </ul>
                            </td>
                        </tr>
                    </tbody>
                </template>
            </table>
        </div>
    </div>
</x-dynamic-component>
