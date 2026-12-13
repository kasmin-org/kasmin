{{--
    N7 (229, supplement): the floating "Save" at the bottom right of forms and settings pages. It appears as soon as the form
    holds something unsaved (the same check as Filament's warning before leaving the page: the data against the hash of the
    saved data), moves along while scrolling and disappears once everything is saved. A click sends the form of the page,
    exactly as its own "Save" (settings pages: every section, as Enter in a field). Keyboard: a normal button in the tab order
    after the form; a screen reader hears "Unsaved changes" once when it appears. While saving it is disabled.
--}}
<div
    x-data="{
        dirty: false,
        timer: null,
        form() {
            return [...$root.closest('.fi-page')?.querySelectorAll('form') ?? []].find((f) => f.hasAttribute('wire:submit')) ?? null
        },
        data() {
            // G1: switches take effect at once – their fields count as saved, also while a dialog asks first.
            const data = { ...$wire.data }
            const keys = Array.isArray($wire.instantSwitchKeys) ? $wire.instantSwitchKeys : []
            const saved = keys.length > 0 && typeof $wire.savedData === 'object' && $wire.savedData !== null ? $wire.savedData : {}
            for (const key of keys) {
                if (key in data && key in saved) {
                    data[key] = saved[key]
                }
            }
            return data
        },
        check() {
            const had = this.dirty
            this.dirty = typeof window.jsMd5 === 'function' && typeof $wire.savedDataHash === 'string' && this.form() !== null
                && window.jsMd5(JSON.stringify(this.data()).replace(/\\/g, '')) !== $wire.savedDataHash
            // The button disappears after saving: the focus goes to the heading of the page instead of getting lost.
            if (had && ! this.dirty && $root.contains(document.activeElement)) {
                const heading = document.querySelector('.fi-header-heading')
                heading?.setAttribute('tabindex', '-1')
                heading?.focus()
            }
        },
        save() {
            this.form()?.requestSubmit()
        },
        init() {
            this.check()
            this.timer = setInterval(() => this.check(), 600)
        },
        destroy() {
            clearInterval(this.timer)
        },
    }"
    class="kasmin-floating-save"
    data-floating-save
>
    <p role="status" class="sr-only" x-text="dirty ? @js(__('admin.unsaved.status')) : ''"></p>
    <div x-cloak x-show="dirty" x-transition.opacity role="region" aria-label="{{ __('admin.unsaved.region') }}"
        class="flex items-center gap-3 rounded-xl bg-white px-4 py-3 shadow-lg ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/20">
        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('admin.unsaved.label') }}</span>
        <x-filament::button type="button" x-on:click="save()" wire:loading.attr="disabled" icon="heroicon-m-check" data-floating-save-button>
            {{ __('admin.settings.save') }}
        </x-filament::button>
    </div>
</div>
