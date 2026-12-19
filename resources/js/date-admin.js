/*
 * The date field of the administration (N11, 33): a text to type into, a button for the calendar of the device. The state on the
 * server is always 2026-12-18, "2026-12-18 14:00" or "14:00". A text that is no date goes to the server as it is – its rule
 * refuses it and the message stands at the field (App\Filament\Support\DateField) – so nothing typed is lost without a word.
 * View: resources/views/components/admin-date.blade.php.
 */
import { parseDate, parseTime, showDate } from './date-text.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('kasminDate', ({ state, separator, withDate, withTime, birth, message }) => ({
        state,
        problem: null,
        date: '',
        time: '',
        written: undefined,

        init() {
            this.show(this.state);
            // Changed by the server or another field (a template, "Registration closes" follows the start).
            this.$watch('state', (value) => value !== this.written && this.show(value));
        },

        show(value) {
            const text = String(value ?? '');
            const time = text.match(/(?:^|[ T])(\d{2}:\d{2})(?::\d{2})?$/)?.[1] ?? '';
            const day = /^\d{4}-\d{2}-\d{2}(?:[ T]|$)/.test(text);
            this.written = value;
            this.problem = null;
            this.date = day ? showDate(text, separator) : (withDate ? text : '');
            this.time = withTime ? time : '';
        },

        write() {
            const day = withDate ? parseDate(this.date, { past: birth }) : null;
            const typed = this.date.trim();
            const time = parseTime(this.time);
            if (day) {
                this.date = showDate(day, separator);
            }
            if (withTime && time) {
                this.time = time;
            } else if (withTime && day && this.time.trim() === '') {
                this.time = '00:00';
            }
            const clock = time ?? (this.time.trim() === '00:00' ? '00:00' : this.time.trim());
            let value = null;
            if (! withDate) {
                value = clock === '' ? null : clock;
            } else if (typed !== '') {
                value = withTime ? `${day ?? typed} ${clock}`.trim() : (day ?? typed);
            }
            // A page without a form (a report) keeps its last date; a form sends the text, so that the server refuses it.
            this.problem = message && typed !== '' && ! day ? message : null;
            if (! this.problem) {
                this.written = value;
                this.state = value;
            }
        },

        open() {
            const calendar = this.$refs.calendar;
            calendar.value = parseDate(this.date, { past: birth }) ?? '';
            try {
                calendar.showPicker();
            } catch {
                this.$refs.text.focus();
            }
        },

        picked() {
            if (this.$refs.calendar.value) {
                this.date = showDate(this.$refs.calendar.value, separator);
                this.write();
                this.$refs.text.focus();
            }
        },
    }));
});
