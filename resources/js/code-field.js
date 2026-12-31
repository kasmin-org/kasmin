// The field for the code of a mail (<x-code-field>): three digits, a hyphen, three digits, and nothing else fits. The hyphen and the capitals come by
// themselves, a pasted line of the mail is searched for the code. Without this script it is an ordinary field; the server reads it just as leniently.
// Everything listens on the document, so the field may come into the page later (the installer).
import { digits, format, LENGTH, read, typed } from './code-text.js';
import { afterClick, say } from './field-message.js';

const shown = new WeakMap(); // what each field showed last
const isCode = (element) => element instanceof HTMLInputElement && element.matches('[data-code-field]');

function show(field, text, caret = text.length) {
    if (field.value !== text) {
        field.value = text;
    }
    shown.set(field, text);
    if (document.activeElement === field) {
        field.setSelectionRange(caret, caret);
    }
}

/** A text from the clipboard or filled in by the browser: a whole code replaces what is there, a piece of one goes to the caret. */
function insert(field, text, start, end) {
    const before = field.value === text ? shown.get(field) ?? '' : field.value, code = read(text);
    if (code !== null) {
        show(field, format(code));
        say(field, '');

        return;
    }
    const piece = digits(text), left = digits(before.slice(0, start)), right = digits(before.slice(end));
    if (piece !== '' && left.length + piece.length + right.length <= LENGTH) {
        const all = format(left + piece + right, right === '');
        show(field, all, right === '' ? all.length : format(left + piece).length);
        say(field, '');
    } else if (piece !== '') {
        show(field, before);
        say(field, field.dataset.notFound ?? '');
    }
}

document.addEventListener('beforeinput', (event) => { // also after another script has put something into the field
    if (isCode(event.target)) { shown.set(event.target, event.target.value); }
});

document.addEventListener('paste', (event) => {
    const field = event.target;
    if (isCode(field) && event.clipboardData) {
        event.preventDefault();
        insert(field, event.clipboardData.getData('text'), field.selectionStart ?? 0, field.selectionEnd ?? 0);
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }
});

document.addEventListener('input', (event) => {
    const field = event.target;
    if (!isCode(field) || field.value === shown.get(field)) {
        return;
    }
    const before = shown.get(field) ?? '';
    if (digits(field.value).length > LENGTH && !['insertText', 'insertCompositionText'].includes(event.inputType)) {
        insert(field, field.value, 0, before.length); // filled in or dropped

        return;
    }
    // The keyboard of a phone may still be at work on this word and would put it in twice if it changed meanwhile: the hyphen comes with the last
    // digit or when it is done. The style sheet shows capitals all the time.
    if (event.isComposing && digits(field.value).length < LENGTH) {
        shown.set(field, field.value);
    } else {
        const next = typed(before, field.value, field.selectionStart ?? field.value.length, event.inputType ?? '');
        show(field, next.text, next.caret);
    }
    say(field, '');
});
document.addEventListener('compositionend', (event) => {
    const field = event.target;
    if (isCode(field)) {
        const next = typed(field.value, field.value, field.selectionStart ?? field.value.length);
        show(field, next.text, next.caret);
    }
});

const problem = (field) => {
    const length = digits(field.value).length;

    return length === LENGTH || (length === 0 && !field.required) ? '' : field.dataset.incomplete ?? '';
};

document.addEventListener('focusout', (event) => {
    const field = event.target;
    if (isCode(field) && digits(field.value) !== '') {
        show(field, format(digits(field.value)));
        if (problem(field) !== '') {
            afterClick(() => field.isConnected && document.activeElement !== field && say(field, problem(field)));
        }
    }
});

// A form with half a code stays here. Buttons that do not check the form (formnovalidate: back, send again) go through.
document.addEventListener('submit', (event) => {
    if (event.submitter?.formNoValidate) {
        return;
    }
    const wrong = [...event.target.elements].find((field) => isCode(field) && field.offsetParent !== null && problem(field) !== '');
    if (wrong) {
        event.preventDefault();
        event.stopImmediatePropagation();
        say(wrong, problem(wrong));
        wrong.focus();
    }
}, true);

document.querySelectorAll('[data-code-field]').forEach((field) => {
    const code = read(field.value);
    show(field, code !== null ? format(code) : field.value);
});
