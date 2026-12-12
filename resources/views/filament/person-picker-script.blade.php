{{--
    Package 22: the behaviour of the field "Choose people" (App\Filament\Support\PersonPicker, view filament.forms.person-picker).
    Registered once per page before Alpine starts. Names and groups are always drawn as text (x-text), never as HTML; the
    found part of a name comes from the server as a separate part and is only underlined here.
--}}
<script>
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('kasminPersonPicker', (config) => ({
            state: config.state,
            multiple: config.multiple,
            events: config.events,
            disabled: config.disabled,
            texts: config.texts,
            known: Object.fromEntries(Object.values(config.known || {}).map((row) => [row.id, row])),
            open: false,
            loading: false,
            search: '',
            mode: 'browse',
            browse: null,
            hits: { people: [], events: [], more: false },
            parts: {},
            expanded: {},
            announce: '',
            request: 0,

            init() {
                this.$watch('state', () => this.learn());
            },
            t(key, replace = {}) {
                let text = this.texts[key] ?? key;
                Object.entries(replace).forEach(([name, value]) => { text = text.replaceAll(':' + name, value); });
                return text;
            },
            chosen() {
                if (this.multiple) {
                    return Array.isArray(this.state) ? this.state.map(Number) : [];
                }
                return this.state ? [Number(this.state)] : [];
            },
            isChosen(id) { return this.chosen().includes(Number(id)); },
            nameOf(id) { return this.known[id]?.label ?? this.t('unknown'); },
            detailOf(id) { return this.known[id]?.detail ?? ''; },
            remember(rows) { (rows || []).forEach((row) => { this.known[row.id] = row; }); },
            async learn() {
                const missing = this.chosen().filter((id) => ! this.known[id]);
                if (missing.length) {
                    this.remember(Object.values(await this.$callSchemaComponentMethod('rowsOfPeople', { ids: missing }, { async: true }) || {}));
                }
            },
            async openPanel() {
                if (this.disabled || this.open) {
                    return;
                }
                this.open = true;
                if (this.search.trim() === '' && this.browse === null) {
                    await this.loadBrowse();
                }
            },
            close(focus = false) {
                this.open = false;
                if (focus) {
                    this.$refs.input.focus();
                }
            },
            async loadBrowse() {
                this.loading = true;
                this.browse = await this.$callSchemaComponentMethod('browsePeople', {}, { async: true });
                this.browse.groups.forEach((group) => this.remember(group.people));
                this.loading = false;
            },
            async find() {
                const search = this.search.trim();
                this.open = ! this.disabled;
                if (search === '') {
                    this.mode = 'browse';
                    if (this.browse === null) {
                        await this.loadBrowse();
                    }
                    return;
                }
                const request = ++this.request;
                this.loading = true;
                const hits = await this.$callSchemaComponentMethod('searchPeople', { search }, { async: true });
                if (request !== this.request) {
                    return; // an older answer: a newer search is on its way
                }
                this.hits = hits;
                this.remember(hits.people);
                this.mode = 'search';
                this.loading = false;
                this.announce = hits.people.length + hits.events.length === 0 ? this.t('no_results')
                    : this.t('results', { count: hits.people.length + hits.events.length }) + (hits.more ? ' ' + this.t('more_results') : '');
            },
            toggle(row) {
                this.remember([row]);
                if (! this.multiple) {
                    this.state = row.id;
                    this.announce = this.t('chosen', { name: row.label });
                    this.search = '';
                    this.mode = 'browse';
                    this.close(true);
                    return;
                }
                const ids = this.chosen();
                if (ids.includes(row.id)) {
                    this.state = ids.filter((id) => id !== row.id);
                    this.announce = this.t('removed', { name: row.label });
                } else {
                    this.state = [...ids, row.id];
                    this.announce = this.t('added', { name: row.label });
                }
            },
            remove(id) {
                const name = this.nameOf(id);
                this.state = this.multiple ? this.chosen().filter((chosen) => chosen !== id) : null;
                this.announce = this.t('removed', { name });
                this.$refs.input.focus();
            },
            async takeAll(kind, key) {
                if (! this.multiple) {
                    return;
                }
                this.loading = true;
                const rows = await this.$callSchemaComponentMethod('allPeopleOf', { kind, key: String(key) }, { async: true });
                this.loading = false;
                this.remember(rows);
                const ids = this.chosen();
                const added = rows.map((row) => row.id).filter((id) => ! ids.includes(id));
                this.state = [...ids, ...added];
                this.announce = this.t('added_many', { count: added.length });
            },
            async more(group) {
                const rows = await this.$callSchemaComponentMethod('morePeople', { group: group.key, offset: group.people.length }, { async: true });
                this.remember(rows);
                group.people = [...group.people, ...rows];
            },
            moreCount(group) { return Math.min(group.count - group.people.length, {{ \App\Support\People\PersonChoice::MORE }}); },
            async expand(event) {
                this.expanded[event.id] = ! this.expanded[event.id];
                if (this.expanded[event.id] && ! this.parts[event.id]) {
                    this.parts[event.id] = await this.$callSchemaComponentMethod('eventParts', { event: event.id }, { async: true });
                }
            },
            move(step, from) {
                const items = [...this.$refs.panel.querySelectorAll('[data-pick]')].filter((el) => el.offsetParent !== null);
                const at = items.indexOf(from);
                if (step < 0 && at <= 0) {
                    this.$refs.input.focus();
                    return;
                }
                items[Math.min(items.length - 1, at + step)]?.focus();
            },
            async down() {
                await this.openPanel();
                this.$nextTick(() => this.$refs.panel.querySelector('[data-pick]')?.focus());
            },
        }));
    });
</script>
