/*
 * The date field of the portal and the public forms (N11, 33; component x-date-input): the page has a text field, the script adds
 * the button for the calendar of the device and checks what is typed when the field is left. Without JavaScript the text field
 * stays, and the server reads the same texts (App\Support\Input\DateText).
 */
import { parseDate, showDate } from './date-text.js';

const ICON = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>';

function wire(field) {
    const { separator, open, invalid, birth } = field.dataset;
    const text = field.querySelector('input');
    const options = { past: birth !== undefined };
    const calendar = Object.assign(document.createElement('input'), { type: 'date', tabIndex: -1, className: 'date-field-calendar', min: text.dataset.min ?? '', max: text.dataset.max ?? '' });
    calendar.setAttribute('aria-hidden', 'true');
    const button = Object.assign(document.createElement('button'), { type: 'button', className: 'date-field-button', innerHTML: ICON });
    button.setAttribute('aria-label', open);

    // The date as 2026-12-18 for others on the page (the age below a birth date), also while it is typed.
    const note = () => {
        text.dataset.date = parseDate(text.value, options) ?? '';
        text.dispatchEvent(new CustomEvent('date:read', { bubbles: true }));
    };
    const check = () => {
        const date = parseDate(text.value, options);
        if (date) {
            text.value = showDate(date, separator);
        }
        text.setCustomValidity(text.value.trim() === '' || date ? '' : invalid);
        note();
    };

    text.addEventListener('input', () => {
        text.setCustomValidity('');
        note();
    });
    text.addEventListener('change', () => {
        check();
        text.reportValidity();
    });
    button.addEventListener('click', () => {
        calendar.value = parseDate(text.value, options) ?? '';
        try {
            calendar.showPicker();
        } catch {
            text.focus();
        }
    });
    calendar.addEventListener('change', () => {
        if (calendar.value) {
            text.value = showDate(calendar.value, separator);
            check();
            text.focus();
        }
    });
    field.append(button, calendar);
    check();
}

document.querySelectorAll('[data-date-field]').forEach(wire);
