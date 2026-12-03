{{--
    A searchable select (combobox, feedback round 02e) for the filters of the admin pages built with Blade (Lists,
    Statistics, …): typing filters the options, but only an existing entry can be chosen – leaving the field without
    choosing puts the chosen entry back. ARIA 1.2 combobox with a list box: arrow keys, Home/End, Enter, Escape, Tab; the
    options are tapped on a phone. Bound with wire:model(.live) like a <select>:

        <x-combobox wire:model.live="event" :options="$events" :label="__('reports.event')" />

    $options: value => label, in the order shown (also an empty value, e.g. "" => "All roles"); $current: the value chosen
    now, shown before JavaScript runs.
--}}
@props(['options' => [], 'label' => '', 'id' => null, 'current' => null, 'inputStyle' => 'border-width:1px;padding:.4rem .6rem'])
@php
    $model = $attributes->wire('model')->value();
    $id ??= 'kasmin-combobox-'.\Illuminate\Support\Str::slug((string) ($model ?: 'field'));
    $list = collect($options)->map(fn ($text, $value) => ['v' => $value, 'l' => (string) $text])->values()->all();
@endphp
<div class="kasmin-combobox text-sm" wire:key="{{ $id }}-{{ md5((string) json_encode($list)) }}" data-combobox="{{ $model }}"
    {{ $attributes->whereStartsWith('wire:model') }} x-modelable="value"
    x-data="{
        value: null,
        options: @js($list),
        query: '',
        typed: false,
        open: false,
        active: -1,
        norm(text) { return String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase() },
        get filtered() {
            const q = this.norm(this.query.trim())
            return this.typed && q !== '' ? this.options.filter(o => this.norm(o.l).includes(q)) : this.options
        },
        same(a, b) { return String(a ?? '') === String(b ?? '') },
        labelOf(v) { const o = this.options.find(o => this.same(o.v, v)); return o ? o.l : '' },
        init() {
            this.$nextTick(() => { this.query = this.labelOf(this.value) })
            this.$watch('value', v => { if (! this.open) this.query = this.labelOf(v) })
        },
        optId(i) { return '{{ $id }}-option-' + i },
        show() {
            this.open = true
            this.typed = false
            this.active = Math.max(0, this.filtered.findIndex(o => this.same(o.v, this.value)))
            this.scroll()
        },
        close() { this.open = false; this.typed = false; this.active = -1; this.query = this.labelOf(this.value) },
        move(step) {
            if (! this.open) return this.show()
            const n = this.filtered.length
            if (n > 0) { this.active = (this.active + step + n) % n; this.scroll() }
        },
        to(index) { if (this.open && this.filtered.length > 0) { this.active = index < 0 ? this.filtered.length - 1 : 0; this.scroll() } },
        choose(o) { if (o !== undefined && ! this.same(o.v, this.value)) this.value = o.v; this.close() },
        scroll() { this.$nextTick(() => document.getElementById(this.optId(this.active))?.scrollIntoView({ block: 'nearest' })) },
    }">
    <label for="{{ $id }}">{{ $label }}</label><br>
    <div class="kasmin-combobox-field">
        <input id="{{ $id }}" type="text" role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-list" aria-expanded="false"
            x-bind:aria-expanded="open ? 'true' : 'false'" x-bind:aria-activedescendant="open && active >= 0 ? optId(active) : null"
            autocomplete="off" spellcheck="false" x-model="query" class="rounded-lg border-gray-300 dark:bg-white/5" style="{{ $inputStyle }}"
            value="{{ collect($list)->first(fn ($o) => (string) $o['v'] === (string) $current)['l'] ?? '' }}"
            x-on:focus="$el.select(); show()" x-on:click="open || show()" x-on:blur="close()"
            x-on:input="typed = true; open = true; active = filtered.length > 0 ? 0 : -1"
            x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
            x-on:keydown.home="to(0)" x-on:keydown.end="to(-1)"
            x-on:keydown.enter.prevent="open ? choose(filtered[active]) : show()"
            x-on:keydown.escape="open && $event.preventDefault(); close()" x-on:keydown.tab="close()">
        <ul id="{{ $id }}-list" role="listbox" aria-label="{{ $label }}" class="kasmin-combobox-list" x-show="open" x-cloak>
            <template x-for="(o, i) in filtered" x-bind:key="String(o.v)">
                <li x-bind:id="optId(i)" role="option" x-bind:aria-selected="same(o.v, value) ? 'true' : 'false'" x-bind:data-active="i === active ? 'true' : null"
                    x-on:mousedown.prevent x-on:click="choose(o)" x-on:mouseenter="active = i" x-text="o.l"></li>
            </template>
            <li class="kasmin-combobox-empty" role="presentation" x-show="filtered.length === 0">{{ __('admin.combobox_none') }}</li>
        </ul>
    </div>
</div>
