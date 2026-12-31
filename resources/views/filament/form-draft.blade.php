{{--
    A draft of a long form in this browser. While the form holds something unsaved, it is kept every
    few seconds in localStorage (one entry per page, record and person); after saving it is removed. When the page is opened
    again with a draft that differs from the form – the session ran out, the browser crashed, the battery was empty – a bar
    offers "Restore" or "Discard". Files chosen for upload are not part of a draft. Only in this browser; nothing goes to the
    server until "Save".
--}}
<div
    x-data="{
        key: @js($key),
        skip: @js($skip),
        draft: null,
        timer: null,
        current() {
            const data = { ...$wire.data }
            for (const field of this.skip) {
                delete data[field]
            }
            return data
        },
        dirty() {
            return typeof window.jsMd5 === 'function' && typeof $wire.savedDataHash === 'string'
                && window.jsMd5(JSON.stringify($wire.data).replace(/\\/g, '')) !== $wire.savedDataHash
        },
        init() {
            try {
                const stored = JSON.parse(localStorage.getItem(this.key) ?? 'null')
                this.draft = stored && typeof stored === 'object' && stored.data ? stored : null
            } catch (e) {
                this.draft = null
            }
            if (this.draft && JSON.stringify(this.draft.data) === JSON.stringify(this.current())) {
                this.forget()
            }
            this.timer = setInterval(() => this.keep(), 3000)
        },
        keep() {
            if (this.draft) {
                return // the older draft stays until it is restored or discarded
            }
            try {
                this.dirty()
                    ? localStorage.setItem(this.key, JSON.stringify({ at: Date.now(), data: this.current() }))
                    : localStorage.removeItem(this.key)
            } catch (e) {}
        },
        when() {
            return this.draft ? new Date(this.draft.at).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }) : ''
        },
        // A draft kept before these fields had a tick of their own: the tick follows the value of the draft.
        ticks(values) {
            if (values === null || typeof values !== 'object') {
                return values
            }
            for (const key of Object.keys(values)) {
                this.ticks(values[key])
                if (['registration_opens_at', 'registration_closes_at', 'answers_until', 'from_date', 'until_date', 'refund_until_days'].includes(key) && ! ((key + '_limited') in values)) {
                    const set = ! [null, ''].includes(values[key]) && (key !== 'registration_closes_at' || values[key] !== values.starts_at)
                    values[key + '_limited'] = ['registration_closes_at', 'answers_until'].includes(key) ? (set ? '1' : '0') : set
                }
            }
            return values
        },
        restore() {
            const data = { ...$wire.data, ...this.ticks(this.draft.data) }
            this.draft = null
            $wire.$set('data', data)
        },
        forget() {
            this.draft = null
            try {
                localStorage.removeItem(this.key)
            } catch (e) {}
        },
        destroy() {
            clearInterval(this.timer)
        },
    }"
    data-form-draft
>
    <div x-cloak x-show="draft" role="region" aria-label="{{ __('admin.draft.region') }}"
        class="mb-4 flex flex-wrap items-center gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm ring-1 ring-amber-600/20 dark:bg-amber-400/10 dark:ring-amber-400/30">
        <span class="text-amber-900 dark:text-amber-200" x-text="@js(__('admin.draft.found')).replace(':date', when())"></span>
        <x-filament::button type="button" size="sm" x-on:click="restore()" icon="heroicon-m-arrow-uturn-left">
            {{ __('admin.draft.restore') }}
        </x-filament::button>
        <x-filament::button type="button" size="sm" color="gray" x-on:click="forget()">
            {{ __('admin.draft.discard') }}
        </x-filament::button>
    </div>
</div>
