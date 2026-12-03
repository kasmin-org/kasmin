{{--
    Search in the settings (S01, 02e). First the page that is open: fields and sections that do not match are hidden, nothing is
    sent to the server. When nothing matches here, the index of the other settings pages (SettingsSearch, only the pages this
    person may open) gives "Found in: page → section" with the field, each a link that opens the page at the section and
    highlights the field (#in=…&find=…). That part of the link is read here, too, also on pages without the field ($search false).
--}}
<div wire:ignore data-settings-search-box class="kasmin-settings-search" @if ($search) style="margin-bottom:1.5rem" @endif x-data="{
    q: '', others: [], none: false, entries: @js($entries),
    norm(text) { return (text || '').replace(/\*/g, '').replace(/\s+/g, ' ').trim().toLowerCase(); },
    root() { return this.$root.closest('.fi-page') || document; },
    filter() {
        const needle = this.q.trim().toLowerCase();
        let local = false;
        this.root().querySelectorAll('.fi-section').forEach((section) => {
            const heading = (section.querySelector('.fi-section-header')?.innerText || '').toLowerCase();
            const whole = needle === '' || heading.includes(needle);
            let any = whole;
            section.querySelectorAll('.fi-fo-field').forEach((field) => {
                const hit = whole || field.innerText.toLowerCase().includes(needle);
                field.closest('[class*=fi-grid-col]')?.style.setProperty('display', hit ? '' : 'none');
                field.style.display = hit ? '' : 'none';
                any = any || hit;
            });
            section.style.display = any ? '' : 'none';
            local = local || (needle !== '' && any);
        });
        const words = needle.split(/\s+/).filter((w) => w !== '');
        this.others = local || words.length === 0 ? [] : this.entries.filter((e) => words.every((w) => e.text.includes(w))).slice(0, {{ \App\Filament\Support\SettingsSearch::MAX_RESULTS }});
        this.none = ! local && words.length > 0 && this.others.length === 0;
    },
    link(e) { return e.url + '#' + new URLSearchParams(e.field ? { in: e.section, find: e.field } : { in: e.section }).toString(); },
    foundIn(e) { return @js(__('admin.settings.search_found_in')).replace(':page', e.page).replace(':section', e.section); },
    jump() {
        const params = new URLSearchParams(window.location.hash.slice(1));
        const section = params.get('in');
        if (! section) { return; }
        const field = params.get('find');
        const target = [...this.root().querySelectorAll('.fi-section')].find((s) => this.norm(s.querySelector('.fi-section-header-heading')?.innerText) === this.norm(section));
        if (! target) { return; }
        let found = target;
        if (field) {
            found = [...target.querySelectorAll('.fi-fo-field')].find((f) => this.norm(f.querySelector('.fi-fo-field-label-content, .fi-fo-field-label')?.innerText).includes(this.norm(field))) || target;
        }
        found.setAttribute('data-settings-found', '');
        found.scrollIntoView({ block: 'center' });
        found.querySelector('input:not([type=hidden]), select, textarea')?.focus({ preventScroll: true });
        setTimeout(() => found.removeAttribute('data-settings-found'), 6000);
    },
}" x-init="$watch('q', () => filter()); setTimeout(() => jump(), 50)">
    @if ($search)
        <input type="search" x-model.debounce.150ms="q" data-settings-search placeholder="{{ __('admin.settings.search') }}" aria-label="{{ __('admin.settings.search') }}"
               style="display:block;width:100%;max-width:28rem;border:1px solid rgba(128,128,128,.45);border-radius:.5rem;padding:.5rem .75rem;font-size:.875rem;background:transparent">
        <div role="status" aria-live="polite">
            <template x-if="others.length > 0">
                <div data-settings-elsewhere style="margin-top:.75rem;max-width:42rem">
                    <p style="font-size:.875rem;opacity:.8">{{ __('admin.settings.search_elsewhere') }}</p>
                    <ul style="margin-top:.25rem;display:flex;flex-direction:column;gap:.25rem">
                        <template x-for="e in others" :key="link(e)">
                            <li><a :href="link(e)" class="underline" style="font-size:.875rem;overflow-wrap:anywhere">
                                <span x-text="foundIn(e)"></span><template x-if="e.field"><span> – <strong x-text="e.field"></strong></span></template>
                            </a></li>
                        </template>
                    </ul>
                </div>
            </template>
            <p x-show="none" x-cloak style="margin-top:.75rem;font-size:.875rem;opacity:.8">{{ __('admin.settings.search_nothing') }}</p>
        </div>
    @endif
    <style>[data-settings-found]{outline:3px solid #f59e0b;outline-offset:4px;border-radius:.5rem;transition:outline-color .3s}</style>
</div>
