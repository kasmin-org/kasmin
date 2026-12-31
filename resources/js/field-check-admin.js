// The fields of the administration, checked when they are left (App\Filament\Support\FieldChecks puts the checks at every field: data-check). No
// request, nothing to add to a field. The message stands where Filament puts the one of the server, says the same, and goes as soon as the value is
// right. Nothing is red at the first key; a stored value nobody has changed is not complained about; an empty required field is said when it is left.
//
// Livewire writes the page again after every request and takes away what it does not know: the messages are put back at once (settle()). Everything
// is kept per element, so a dialog that is opened again starts without messages.
import { parseDate, parseTime, showDate } from './date-text.js';
import { afterClick } from './field-message.js';
import { message, partners, problem } from './field-rules.js';

const FIELD = '[data-check]';
const { texts, separator } = JSON.parse(document.getElementById('kasmin-field-texts').dataset.texts);
/** field => { start: the value when it was entered, said: our message or '', value: the one it is about, touched: typed into, changed: since the last request } */
const states = new WeakMap(), speaking = new Set();
const stateOf = (field) => states.get(field) ?? states.set(field, { start: null, said: '', value: '', touched: false, changed: false }).get(field);
const parsed = new Map(); // the attribute as text => its content: the same for the rows of a repeater, and unchanged over many requests

function about(field) {
    const text = field.dataset.check;
    if (!parsed.has(text)) {
        parsed.set(text, JSON.parse(text));
    }

    return parsed.get(text);
}
const inputs = (field) => [...field.querySelectorAll('input.fi-input, textarea, select')].filter((input) => input.closest(FIELD) === field);
const isDate = (field) => about(field).r.some(([name]) => name === 'date');

/** { value, readable }: what stands in the field, a date as 2026-12-18 14:00. */
function read(field) {
    const [first, second] = inputs(field);
    if (!first) {
        return { value: '', readable: true };
    }
    if (!isDate(field)) {
        return { value: first.value, readable: !first.validity?.badInput };
    }
    const withDate = field.querySelector('.kasmin-date-day') !== null, clock = withDate ? second : first;
    const day = withDate ? parseDate(first.value, { past: field.querySelector('.kasmin-date')?.dataset.birth !== undefined }) : '', typed = withDate ? first.value.trim() : '', time = clock?.value.trim() ?? '';
    if (typed === '' && (withDate || time === '')) {
        return { value: '', readable: true };
    }
    const hours = time === '' ? '00:00' : parseTime(time);

    return { value: [day, clock ? hours : ''].filter(Boolean).join(' '), readable: (!withDate || day !== null) && (!clock || hours !== null) };
}

const root = (field) => field.closest('form, .fi-modal, [wire\\:id]') ?? document;
const siblings = (field) => [...root(field).querySelectorAll(FIELD)];
/** The text of the problem, or ''. */
function find(field) {
    const { n, r } = about(field), { value, readable } = read(field), all = r.some(([, param]) => [param].flat().some((one) => String(one)[0] === '@')) ? siblings(field) : [];
    const partner = (path) => all.find((one) => about(one).p === path);
    const numeric = r.some(([name]) => name === 'numeric' || name === 'integer');
    const checks = r.filter((check) => partners([check]).every((path) => partner(path))); // a partner that is not on the page: only the server knows
    const failed = problem(value, checks, { readable, numeric, other: (path) => read(partner(path)).value });

    return failed === null ? '' : message(failed, texts, { name: n, value: value.trim(), numeric, nameOf: (path) => about(partner(path)).n,
        decimal: separator === '.' ? ',' : '.', showDate: (text) => [showDate(text, separator), / (?!00:00|23:59)/.test(text) ? text.slice(11, 16) : ''].filter(Boolean).join(' ') });
}

const ofServer = (field) => [...field.querySelectorAll('[data-validation-error]')].find((element) => element.closest(FIELD) === field) ?? null;
/** Marks the elements as wrong or not, and names the message to screen readers. */
function mark(field, id) {
    inputs(field).forEach((input) => {
        const described = (input.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((one) => one !== '' && !one.endsWith('-error') && !one.endsWith('-check'));
        id ? input.setAttribute('aria-invalid', 'true') : input.removeAttribute('aria-invalid');
        [...(id ? [id] : []), ...described].length ? input.setAttribute('aria-describedby', [...(id ? [id] : []), ...described].join(' ')) : input.removeAttribute('aria-describedby');
        input.closest('.fi-input-wrp')?.classList.toggle('fi-invalid', Boolean(id));
    });
}
function say(field, text) {
    const state = stateOf(field), server = ofServer(field), id = (inputs(field)[0]?.id || about(field).p) + '-check';
    let p = document.getElementById(id);
    state.said = text;
    state.value = read(field).value;
    speaking[text === '' ? 'delete' : 'add'](field);
    if (server) {
        server.hidden = true; // about a value that is no longer there
    }
    if (text === '') {
        p?.remove();
    } else {
        if (!p) {
            p = Object.assign(document.createElement('p'), { id, className: 'fi-fo-field-wrp-error-message' });
            p.setAttribute('aria-live', 'polite');
            p.dataset.fieldCheck = '';
            (field.querySelector('.fi-fo-field-content-col') ?? field).append(p);
        }
        if (p.textContent !== text) {
            p.textContent = text;
        }
    }
    mark(field, text === '' ? '' : id);
}

const fieldOf = (event) => (event.target instanceof Element ? event.target.closest(FIELD) : null);
document.addEventListener('focusin', (event) => {
    const field = fieldOf(event), state = field && stateOf(field);
    if (state && !field.contains(event.relatedTarget)) {
        state.start = read(field);
    }
});
document.addEventListener('focusout', (event) => {
    const field = fieldOf(event);
    if (!field || field.contains(event.relatedTarget)) {
        return;
    }
    // Later than the event "change", in which a date is written out, and never while a mouse button is held down: the click would miss.
    setTimeout(() => afterClick(() => field.isConnected && !field.contains(document.activeElement) && left(field)));
});
function left(field) {
    const state = stateOf(field), now = read(field), same = state.start === null ? !state.touched : state.start.value === now.value && state.start.readable === now.readable;
    // A message of the server about this very value stays; what was there before and is unchanged is not complained about.
    if ((ofServer(field) && !state.changed) || (same && state.said === '' && !(now.value === '' && now.readable))) {
        return;
    }
    say(field, find(field));
    // The other one of a pair is wrong or right by what stands here: an end before the start.
    siblings(field).filter((other) => other !== field && partners(about(other).r).includes(about(field).p) && (read(other).value !== '' || stateOf(other).said !== ''))
        .filter((other) => stateOf(other).said !== '' || !ofServer(other)).forEach((other) => say(other, find(other)));
}
const typing = (event) => {
    const field = fieldOf(event);
    if (!field) {
        return;
    }
    stateOf(field).changed = stateOf(field).touched = true;
    if (stateOf(field).said !== '' || (ofServer(field) && !ofServer(field).hidden)) {
        // Corrected: the message goes as soon as the value is right, and never gets another one while somebody types.
        say(field, stateOf(field).said === '' ? '' : find(field));
    }
};
document.addEventListener('input', typing);
document.addEventListener('change', typing);

// What a field for numbers cannot read ("10-14") reaches the server as an empty value, and saving would empty what is stored. So nothing that saves gets
// through while such a field is there – also on another tab, in a closed section or a closed row: it is opened, and the field says why. The form or dialog a
// button saves, or the section of a settings page with its own "Save".
const SAVES = /\b(save|create|callMountedAction)/;
function stopped(area) {
    const field = [...area.querySelectorAll(FIELD)].find((one) => !isDate(one) && !read(one).readable);
    if (!field) {
        return false;
    }
    say(field, find(field));
    const hidden = field.offsetParent === null;
    for (let around = field; around; around = around.parentElement) {
        around.dispatchEvent(new CustomEvent('expand')); // tabs, sections and rows of Filament open themselves with it
    }
    setTimeout(() => {
        field.scrollIntoView({ block: 'center' });
        inputs(field)[0]?.focus({ preventScroll: true });
    }, hidden ? 250 : 0);

    return true;
}
document.addEventListener('submit', (event) => {
    if (stopped(event.target)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);
document.addEventListener('click', (event) => {
    const button = event.target.closest?.('button, a'), does = [...(button?.attributes ?? [])].filter(({ name }) => /^(wire:click|x-on:click|@click)/.test(name)).map(({ value }) => value).join(' ');
    if (button && button.type !== 'submit' && SAVES.test(does) && stopped(/save_section/.test(does) ? button.closest('.fi-section') : button.closest('form, .fi-modal, [wire\\:id]') ?? document)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);

/** After an answer of the server: its messages win, ours come back where the page was written again. */
function settle(component) {
    [...speaking].forEach((field) => {
        const state = stateOf(field), server = ofServer(field);
        if (!field.isConnected) {
            speaking.delete(field);
        } else if (server && !state.changed) {
            document.getElementById((inputs(field)[0]?.id || about(field).p) + '-check')?.remove();
            state.said = '';
            speaking.delete(field);
            mark(field, server.id);
        } else {
            // Another value put in by the page (emptied for the next entry, a template): nobody has left that one yet.
            const theirs = read(field).value !== state.value && !field.contains(document.activeElement);
            say(field, theirs ? '' : find(field));
        }
    });
    component.el.querySelectorAll('[data-validation-error]').forEach((server) => {
        const field = server.closest(FIELD);
        if (field && ofServer(field) === server) {
            server.hidden = stateOf(field).changed; // typed on while the answer was under way
            if (!server.hidden) {
                mark(field, server.id);
            }
        }
    });
    // The date fields are not written again (wire:ignore): a message that is gone is taken off here.
    component.el.querySelectorAll('.kasmin-date [aria-invalid]').forEach((input) => {
        const field = input.closest(FIELD);
        if (field && stateOf(field).said === '' && (!ofServer(field) || ofServer(field).hidden)) {
            mark(field, '');
        }
    });
}
document.addEventListener('livewire:init', () => {
    window.Livewire.interceptMessage(({ message: request, onSuccess }) => {
        // What is typed until now goes along: what comes back is about these values.
        request.component.el.querySelectorAll(FIELD).forEach((field) => { if (states.has(field)) { stateOf(field).changed = false; } });
        onSuccess(({ onMorphed }) => onMorphed(() => settle(request.component)));
    });
});
