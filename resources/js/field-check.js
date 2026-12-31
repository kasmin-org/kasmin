// Every field of the portal, the public forms, the login and the installer (views with layouts.plain), checked when it is left and before the form
// is sent. The checks are read from the field itself – type, required, min, max, minlength, step, pattern – so a new field needs nothing more:
//
//   data-check="iban|phone|dotless-email|decimal"   what the type does not say
//   data-message="…"                                what is said when the pattern does not fit; data-required-message: when it is empty
//   data-required-with="contacts[0][name]"          required as soon as that field is filled in
//
// The message stands below the field and goes as soon as the value is right. What came with the page and is unchanged is never complained about: the
// server decides. Buttons with formnovalidate go through. Without JavaScript the browser checks what it can; the server always checks everything.
import { parseDate, showDate } from './date-text.js';
import { afterClick, say } from './field-message.js';
import { message, problem } from './field-rules.js';

const { texts, separator } = JSON.parse(document.getElementById('kasmin-field-texts').dataset.texts);
const OTHER = '[data-code-field], [data-password], [data-password-again], [type=hidden], [type=submit], [type=button], [type=radio], [tabindex="-1"]'; // checked elsewhere, or nothing to check
const isField = (field) => field instanceof Element && field.matches('input[name], select[name], textarea[name]') && field.form?.method === 'post' && !field.matches(OTHER);
const isDate = (field) => field.closest('[data-date-field]') !== null;
const wrong = (field) => field.getAttribute('aria-invalid') === 'true';

function checks(field) {
    const { check, message: own, requiredMessage, requiredWith, min, max } = field.dataset, type = field.type, list = [];
    if (field.required) { list.push(['required', null, requiredMessage]); }
    if (requiredWith) { list.push(['required_with', ['@' + requiredWith], requiredMessage]); }
    if (isDate(field)) {
        list.push(['date', null, field.closest('[data-date-field]').dataset.invalid]);
        if (min) { list.push(['after_or_equal', min]); }
        if (max) { list.push(['before_or_equal', max]); }
    }
    if (type === 'email') { list.push(check === 'dotless-email' ? ['regex', ['^[^@\\s]+@[^@\\s]+$', 'u'], texts.email] : ['email']); }
    if (type === 'tel') { list.push(['phone']); }
    if (type === 'url') { list.push(['url']); }
    if (check === 'iban') { list.push(['iban']); }
    if (check === 'decimal') { list.push(['regex', ['^[+-]?[\\d ]*[.,]?\\d+$', ''], texts.numeric]); }
    if (type === 'number') {
        list.push(['numeric'], ...(field.step === '0.01' ? [['amount']] : []), ...(field.min !== '' ? [['min', field.min]] : []), ...(field.max !== '' ? [['max', field.max]] : []));
    }
    if (field.minLength > 0) { list.push(['min', field.minLength]); }
    if (field.pattern) { list.push(['regex', ['^(?:' + field.pattern + ')$', 'u'], own ?? texts.regex]); }

    return list;
}

/** The name of the field as the page shows it, without the star of a required one. */
function nameOf(field) {
    const label = document.querySelector(`label[for="${CSS.escape(field.id || '-')}"]`) ?? field.closest('label'), copy = (label?.querySelector('span:not([aria-hidden], .sr-only)') ?? label)?.cloneNode(true);
    copy?.querySelectorAll('[aria-hidden], .sr-only, input').forEach((element) => element.remove());

    return field.getAttribute('aria-label') ?? copy?.textContent.replace('*', '').trim() ?? '';
}

/** What is wrong with the field, or ''. */
function find(field) {
    if (field.type === 'checkbox') {
        return field.required && !field.checked ? field.dataset.requiredMessage ?? texts.required : '';
    }
    const date = isDate(field), day = date ? parseDate(field.value, { past: field.closest('[data-date-field]').dataset.birth !== undefined }) : null;
    const value = date ? day ?? field.value : field.value, readable = date ? field.value.trim() === '' || day !== null : !field.validity?.badInput;
    const about = { readable, numeric: field.type === 'number', other: (name) => field.form.elements[name]?.value ?? '' }, failed = problem(value, checks(field), about);

    return failed === null ? '' : message(failed, texts, { ...about, name: nameOf(field), value: field.value, decimal: separator === '.' ? ',' : '.', showDate: (text) => showDate(text, separator) });
}
/** As the page brought it: only the server knows more about it, and a message it has written stays. */
const asItCame = (field) => (field.type === 'checkbox' ? field.checked === field.defaultChecked : field.value === (field.defaultValue ?? ''));

/** Fields the server refused as they stand here: what it has written about them stays until they are changed. */
const refused = new WeakSet(document.querySelectorAll('[aria-invalid="true"]'));

/** Says what is wrong with the field, or takes the message away. Returns whether it is right. */
function check(field) {
    if (wrong(field) && asItCame(field) && field.value !== '' && field.type !== 'checkbox' && !refused.has(field)) {
        say(field, ''); // typed in again as it came with the page: stored, so nothing is wrong with it

        return true;
    }
    const text = find(field);
    if (text !== '' || (wrong(field) && !asItCame(field))) {
        say(field, text);
    }

    return text === '';
}

document.addEventListener('focusout', (event) => {
    const date = event.target.closest?.('[data-date-field]'), field = date?.querySelector('input') ?? event.target; // the calendar button belongs to its field
    if (isField(field) && !date?.contains(event.relatedTarget)) {
        // A message that comes while a button is held down would move the button away.
        setTimeout(() => afterClick(() => {
            if (field.isConnected && document.activeElement !== field && (!asItCame(field) || (field.value === '' && !wrong(field)))) {
                check(field);
                // A field that is required only because of this one, once it was left empty itself.
                [...field.form.elements].filter((other) => other.dataset?.requiredWith === field.name && wrong(other)).forEach(check);
            }
        }));
    }
});
// While it is corrected, and what a script writes into it: the message goes as soon as the value is right; a new one comes only when the field is left.
['input', 'change'].forEach((type) => document.addEventListener(type, (event) => {
    if (isField(event.target) && wrong(event.target)) {
        check(event.target);
    }
}));

// A question with choices: what the server said about it is over once something is chosen.
document.addEventListener('change', ({ target }) => {
    const group = target.matches?.('input[type=radio], input[type=checkbox]') ? target.closest('fieldset') : null;
    const message = group && [...group.querySelectorAll('[data-field-error]')].find((element) => (target.getAttribute('aria-describedby') ?? '').split(/\s+/).includes(element.id));
    if (message && message.textContent !== '') {
        message.textContent = '';
        [group, ...group.querySelectorAll('[aria-invalid]')].forEach((element) => element.removeAttribute('aria-invalid'));
    }
});

// In the capture phase: a form with errors does not start the check against spam, and nothing asks "Are you sure?" about it.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form.method !== 'post' || event.submitter?.formNoValidate) {
        return;
    }
    const failed = [...form.elements].filter((field) => isField(field) && !field.disabled && field.offsetParent !== null
        && !(asItCame(field) && field.value !== '' && field.type !== 'checkbox' && !wrong(field))).filter((field) => !check(field));
    if (failed.length > 0) {
        event.preventDefault();
        event.stopImmediatePropagation();
        failed[0].focus();
    }
}, true);

// Only now, so that the browser checks where this script does not run: its bubbles are in its own language, one field at a time, and gone after a moment.
document.querySelectorAll('form').forEach((form) => { form.noValidate ||= form.method === 'post'; });
