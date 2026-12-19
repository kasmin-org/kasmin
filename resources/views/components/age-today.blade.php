@props(['for', 'value' => null])
{{--
    The age as of today below a field of the birth date (package 12b, App\Support\People\AgeToday): the server writes it for the
    value it knows (after sending the form), the script updates it at once while the date is typed. A date in the future gets
    a hint instead of an age. $for is the id of the input.
--}}
<p id="{{ $for }}-age" class="mt-1 text-sm text-kasmin-muted" data-age-today data-for="{{ $for }}" data-texts="{{ json_encode(\App\Support\People\AgeToday::texts()) }}" aria-live="polite">{{ \App\Support\People\AgeToday::text($value) }}</p>
@once
    <script>
        (() => {
            // The same rule as AgeToday::text(): full years up to today, a date after today is a typing error.
            const text = (value, t) => {
                const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(value || '');
                if (!m) return '';
                const now = new Date(), born = [+m[1], +m[2], +m[3]], today = [now.getFullYear(), now.getMonth() + 1, now.getDate()];
                const before = (a, b) => a[0] !== b[0] ? a[0] < b[0] : (a[1] !== b[1] ? a[1] < b[1] : a[2] < b[2]);
                if (before(today, born)) return t.future;
                const age = today[0] - born[0] - (before([0, today[1], today[2]], [0, born[1], born[2]]) ? 1 : 0);
                return age === 0 ? t.zero : (age === 1 ? t.one : t.many.replace(':age', String(age)));
            };
            const wire = (out) => {
                const input = document.getElementById(out.dataset.for), t = JSON.parse(out.dataset.texts);
                if (!input) return;
                const update = () => { out.textContent = text(input.dataset.date ?? input.value, t); };
                input.addEventListener('date:read', update); // the date field has read what is typed (resources/js/date-page.js)
                update();
            };
            const all = () => document.querySelectorAll('[data-age-today]').forEach(wire);
            document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', all) : all();
        })();
    </script>
@endonce
