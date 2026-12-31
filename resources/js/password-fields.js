// A new password and its repetition (<x-password-fields>), checked while they are typed: what is missing, what is right, and red only once something is
// really wrong – the first field too short when it is left, the second as soon as it differs. The server checks both again.
import { afterClick, say } from './field-message.js';
import { first, second } from './password-text.js';

const PAIR = '[data-password-pair]';
const left = new WeakSet(); // fields that were left once: from then on what is missing is an error
const parts = (pair) => ({
    password: pair.querySelector('[data-password]'), again: pair.querySelector('[data-password-again]'), box: pair.querySelector('[data-password-again-box]'),
    empty: pair.querySelector('[data-password-empty]'), required: pair.hasAttribute('data-required'), texts: pair.dataset,
});

/** Says what is to be said; returns the first field that is wrong, or null. $all: as if both fields had been left. */
function check(pair, all = false) {
    const { password, again, box, empty, required, texts } = parts(pair);
    const one = first(password.value, { min: Number(texts.min), max: Number(texts.max) }), nothing = one.state === 'empty';
    if (nothing) {
        again.value = '';
        left.delete(again);
        if (!all) { left.delete(password); }
    }
    box.hidden = nothing && !required;
    if (empty) { empty.hidden = !nothing; }

    const two = nothing ? 'empty' : second(password.value, again.value), gone = (field) => all || left.has(field);
    const missing = one.missing === 1 ? texts.missingOne : (texts.missing ?? '').replace(':count', one.missing);
    let wrong = null;
    if (one.state === 'ok') {
        say(password, texts.longEnough, 'ok');
    } else if (one.state === 'long' || (one.state === 'short' && gone(password)) || (nothing && required && all)) {
        say(password, one.state === 'long' ? texts.tooLong : nothing ? texts.needed : texts.tooShort + ' ' + missing);
        wrong = password;
    } else {
        say(password, one.state === 'short' ? missing : '', 'hint');
    }
    if (two === 'ok') {
        say(again, texts.same, 'ok');
    } else if (!nothing && (two === 'different' || gone(again))) {
        say(again, two === 'empty' ? texts.repeat : texts.different);
        wrong ??= again;
    } else {
        say(again, '', 'hint');
    }

    return wrong;
}

/** Checks the passwords in $root before something is sent: with a mistake the focus goes there and the answer is false. */
export function passwordsRight(root) {
    const wrong = [...root.querySelectorAll(PAIR)].filter((pair) => pair.offsetParent !== null).map((pair) => check(pair, true)).find(Boolean);
    wrong?.focus();

    return !wrong;
}

/** Empties the passwords in $root. */
export function clearPasswords(root) {
    root.querySelectorAll(PAIR).forEach((pair) => {
        parts(pair).password.value = '';
        check(pair);
    });
}

document.addEventListener('input', (event) => {
    const pair = event.target.closest?.(PAIR);
    if (pair) { check(pair); }
});
document.addEventListener('focusout', (event) => {
    const field = event.target, pair = field.closest?.(PAIR);
    if (pair && field.value !== '') {
        left.add(field);
        afterClick(() => pair.isConnected && check(pair));
    }
});
document.addEventListener('submit', (event) => {
    if (!event.submitter?.formNoValidate && !passwordsRight(event.target)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);
document.querySelectorAll(PAIR).forEach((pair) => check(pair)); // the browser may have filled them in again
