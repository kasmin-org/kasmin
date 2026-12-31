// The message below a field, for the fields that are checked in the browser (field-check.js, code-field.js, password-fields.js). Styles: resources/css/fields.css.

/** The paragraph of the message: "<id>-error", in the page already or made here, below the field and outside of its label. */
function paragraph(field) {
    const id = (field.id || field.name) + '-error';
    let p = document.getElementById(id);
    if (!p) {
        p = document.createElement('p');
        p.id = id;
        p.className = 'field-message';
        (field.closest('label') ?? field.closest('.date-field') ?? field).insertAdjacentElement('afterend', p);
    }
    const described = (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
    if (!described.includes(id)) {
        field.setAttribute('aria-describedby', [id, ...described].join(' '));
    }

    return p;
}

/**
 * Says something at the field, or nothing with an empty text. $kind: "error" marks the field as wrong, "ok" says that it is right, "hint" what is
 * still missing. The sign in front comes from the style sheet, the text says the same in words. A hint that changes with every key is not read out.
 */
export function say(field, text, kind = 'error') {
    const p = paragraph(field);
    if (p.textContent !== text || p.dataset.kind !== kind) {
        p.setAttribute('aria-live', kind === 'hint' ? 'off' : 'polite');
        p.dataset.kind = kind;
        p.textContent = text;
    }
    p.hidden = text === '';
    if (kind === 'error' && text !== '') {
        field.setAttribute('aria-invalid', 'true');
    } else {
        field.removeAttribute('aria-invalid');
    }
}

let pressed = false;
const waiting = [];
document.addEventListener('pointerdown', () => { pressed = true; }, true);
const released = () => setTimeout(() => {
    pressed = false;
    waiting.splice(0).forEach((work) => work());
});
['pointerup', 'pointercancel', 'dragend'].forEach((name) => document.addEventListener(name, released, true));
window.addEventListener('blur', released);

/** Runs $work now, or after the click that is under way: a message that appears while the button is held down would move what is clicked. */
export function afterClick(work) {
    if (pressed) {
        waiting.push(work);
    } else {
        work();
    }
}
