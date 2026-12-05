{{--
    The age as of today below the birth date in the person form (package 12b): written by the server for the value it knows,
    updated by Alpine at once from the state of the field on the page (no request) – the same rule as AgeToday::text() and
    the component x-age-today of the portal.
--}}
<span data-age-today aria-live="polite" x-data="{
        t: @js(\App\Support\People\AgeToday::texts()),
        text(value) {
            const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(value || '');
            if (!m) return '';
            const now = new Date(), born = [+m[1], +m[2], +m[3]], today = [now.getFullYear(), now.getMonth() + 1, now.getDate()];
            const before = (a, b) => a[0] !== b[0] ? a[0] < b[0] : (a[1] !== b[1] ? a[1] < b[1] : a[2] < b[2]);
            if (before(today, born)) return this.t.future;
            const age = today[0] - born[0] - (before([0, today[1], today[2]], [0, born[1], born[2]]) ? 1 : 0);
            return age === 0 ? this.t.zero : (age === 1 ? this.t.one : this.t.many.replace(':age', String(age)));
        },
    }" x-text="text($wire.$get(@js($path)))">{{ \App\Support\People\AgeToday::text($value) }}</span>
