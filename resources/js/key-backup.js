// "Save the key" on the backups page (resources/views/filament/pages/backups-key.blade.php): the code only when the server asks for it, everything typed
// stays, and the file is made in the browser from the answer, so that the page knows whether it arrived.
import { say } from './field-message.js';
import { clearPasswords, passwordsRight } from './password-fields.js';

const WAIT = 30; // seconds before the code can be sent again

function start(box) {
    const find = (selector) => box.querySelector(selector), all = (selector) => [...box.querySelectorAll(selector)];
    const form = find('[data-key-form]'), code = find('[data-code-field]'), again = find('[data-key-again]'), link = find('[data-key-link]'), texts = JSON.parse(box.dataset.texts);
    let freshUntil = Date.now() + 1000 * Number(box.dataset.fresh); // the server decides, this is only what to show
    let busy = false, clock = null;

    const how = () => form.elements.how.value;
    const isFresh = () => Date.now() < freshUntil;
    const hide = (elements, hidden) => elements.forEach((element) => { element.hidden = hidden(element); });
    const showHow = () => hide(all('[data-key-how]'), (element) => element.dataset.keyHow !== how());
    function step(name) {
        box.dataset.step = name;
        hide(all('[data-key-step]'), (element) => element.dataset.keyStep !== name);
    }
    function problem(text, kind = 'error') {
        find('[data-key-problem]').dataset.kind = kind;
        find('[data-key-problem]').textContent = text;
        find('[data-key-problem]').hidden = text === '';
    }

    /** The answer, or null after saying what went wrong. */
    async function post(url, data) {
        problem('');
        busy = true;
        all('[data-key-step] button').forEach((button) => { button.setAttribute('aria-disabled', 'true'); button.style.opacity = '.6'; });
        try {
            const response = await fetch(url, { method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (response.ok) { return await response.json(); }
            if (response.status === 422) { refused((await response.json()).errors ?? {}); } else {
                problem(response.status === 429 ? texts.often : [401, 403, 419].includes(response.status) ? texts.session : texts.silent);
            }
        } catch {
            problem(texts.silent);
        } finally {
            busy = false;
            all('[data-key-step] button').forEach((button) => { button.removeAttribute('aria-disabled'); button.style.opacity = ''; });
        }

        return null;
    }
    function refused(errors) {
        const [name, messages] = Object.entries(errors)[0] ?? ['', [texts.silent]], text = messages[0];
        if (name === 'code') {
            say(code, text);
            code.focus();
            code.select();
        } else if (name === 'password' && form.elements.password) {
            say(form.elements.password, text);
            form.elements.password.focus();
        } else {
            if (name === 'confirm') {
                freshUntil = 0;
                step('mail');
            }
            problem(text, name === 'confirm' ? 'warning' : 'error');
            find('[data-key-problem]').focus();
        }
    }

    function count() {
        clearInterval(clock);
        const until = Date.now() + 1000 * WAIT;
        const tick = () => {
            const seconds = Math.ceil((until - Date.now()) / 1000);
            again.disabled = seconds > 0;
            again.textContent = seconds > 0 ? texts.againIn.replace(':seconds', seconds) : texts.again;
            if (seconds <= 0) { clearInterval(clock); }
        };
        tick();
        clock = setInterval(tick, 1000);
    }
    async function send() {
        const token = new FormData();
        token.set('_token', form.elements._token.value);
        const answer = await post(box.dataset.codeUrl, token);
        if (answer) {
            step('code');
            find('[data-key-sent]').textContent = texts.sent.replace(':address', answer.to);
            code.value = '';
            say(code, '');
            code.focus();
            count();
        }
    }

    async function save() {
        const data = new FormData(form);
        if (how() !== 'file') { ['password', 'password_confirmation'].forEach((name) => data.delete(name)); }
        if (box.dataset.step !== 'code') { data.delete('code'); }
        forget();
        const answer = await post(form.action, data);
        if (!answer) { return; }
        const state = find('[data-key-state]');
        state.dataset.kind = 'ok';
        state.textContent = answer.saved;
        state.removeAttribute('data-key-never');
        state.setAttribute('data-key-saved', '');
        window.Livewire?.dispatch('system-notifications-changed');
        clearPasswords(form);
        code.value = '';
        step(isFresh() ? 'fresh' : 'mail');
        if (answer.file) {
            // The link stays: where the browser does not begin the download by itself, a tap on it does.
            link.href = URL.createObjectURL(new Blob([answer.file.text], { type: 'application/octet-stream' }));
            link.download = link.textContent = answer.file.name;
            link.click();
            find('[data-key-file]').hidden = false;
            find('[data-key-file]').focus();
        } else {
            find('[data-key]').textContent = answer.lines;
            find('[data-key-shown]').hidden = false;
            find('[data-key-shown]').focus();
        }
    }
    /** Takes the key out of the page again. */
    function forget() {
        if (link.href.startsWith('blob:')) { URL.revokeObjectURL(link.href); }
        link.href = '#key-backup';
        link.removeAttribute('download');
        find('[data-key]').textContent = '';
        find('[data-key-file]').hidden = find('[data-key-shown]').hidden = true;
    }

    form.addEventListener('change', (event) => { if (event.target.name === 'how') { showHow(); problem(''); } });
    form.addEventListener('submit', (event) => { // a wrong password or half a code has stopped it before (password-fields.js, code-field.js)
        event.preventDefault();
        if (!busy) { box.dataset.step === 'mail' ? send() : save(); }
    });
    again.addEventListener('click', () => { if (!busy && passwordsRight(form)) { send(); } });
    find('[data-key-hide]').addEventListener('click', () => { forget(); find('[data-key-state]').scrollIntoView({ block: 'center' }); form.elements.how[1].focus({ preventScroll: true }); });
    window.addEventListener('pagehide', forget);

    // Ten minutes after the login a code is needed: the page says so before somebody presses the button.
    function grownOld() {
        if (box.dataset.step === 'fresh' && !isFresh() && !busy) {
            const here = find('[data-key-step=fresh]').contains(document.activeElement);
            step('mail');
            if (here) { find('[data-key-step=mail] button').focus({ preventScroll: true }); }
        }
    }
    setTimeout(grownOld, Math.max(0, freshUntil - Date.now()) + 50);
    document.addEventListener('visibilitychange', grownOld);
    showHow(); // the browser keeps the choice when the page is loaded again
}

document.querySelectorAll('[data-key-backup]').forEach(start);
