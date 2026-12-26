/*
 * The country field of the installer, the portal and the public forms (resources/views/public/country-select.blade.php): the page has a
 * plain <select>, the script puts a field with a search in front of it – by the name or the code, "öst" finds Österreich. The <select> keeps
 * the value and is what is sent; without JavaScript it is the field.
 */
import { Suggestions, announce, describe, plain } from './suggestions.js';

const shown = []; // per field: writes the chosen country into it again

function wire(select) {
    const field = Object.assign(document.createElement('input'), { type: 'text', autocomplete: 'off', spellcheck: false, className: `${select.className} suggestions-field`, placeholder: select.options[0].text });
    describe(field);
    for (const name of ['aria-describedby', 'aria-invalid']) {
        if (select.hasAttribute(name)) {
            field.setAttribute(name, select.getAttribute(name));
        }
    }
    const first = Number(select.dataset.first);
    const options = [...select.options].map((option, i) => {
        const [code, name] = option.value === '' ? ['', option.text] : [option.value, option.text.split(' – ').slice(1).join(' – ')];
        return { text: option.text, value: option.value, code: plain(code), name: plain(name), line: i === first + 1 };
    });
    let typed = false;

    /** How well a country fits what is typed: its code, the beginning of the name or of a word, anywhere ("öst" is not in Costa Rica); 9: not at all. */
    const rank = ({ code, name, text }, wanted) => (code === wanted ? 0 : name.startsWith(wanted) ? 1 : name.includes(` ${wanted}`) ? 2
        : text.slice(5).toLowerCase().includes(field.value.trim().toLowerCase()) ? 3 : 9);
    const matches = () => {
        const wanted = plain(field.value.replace(/^[a-z]{2} – /i, ''));
        if (!typed || wanted === '') {
            return options;
        }
        return options.filter((o) => o.value !== '' && rank(o, wanted) < 9).sort((a, b) => rank(a, wanted) - rank(b, wanted)).map((o) => ({ ...o, line: false }));
    };
    const showChosen = () => {
        typed = false;
        field.value = select.value === '' ? '' : select.selectedOptions[0]?.text ?? '';
    };
    const choose = ({ value }) => {
        const changed = select.value !== value;
        select.value = value;
        showChosen();
        if (document.activeElement === field) {
            field.select(); // typing on looks for another country instead of adding to this one
        }
        if (changed) {
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };
    const list = new Suggestions(field, { label: select.dataset.label, choose });
    const open = () => {
        const found = matches();
        const chosen = found.findIndex((o) => o.value === select.value);
        list.show(found.map((o) => ({ ...o, chosen: o.value === select.value })), { active: typed ? (found.length > 0 ? 0 : -1) : chosen, note: found.length === 0 ? select.dataset.none : '' });
        if (typed) {
            announce(found.length === 0 ? select.dataset.none : select.dataset.count.replace(':count', found.length));
        }
    };

    field.addEventListener('focus', () => field.select());
    field.addEventListener('click', () => {
        if (!list.open) {
            open();
            setTimeout(() => typed || field.select()); // the browser puts the cursor there after the click
        }
    });
    field.addEventListener('input', () => {
        typed = true;
        open();
    });
    field.addEventListener('keydown', (event) => {
        if (!list.open && !event.defaultPrevented && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            open();
        }
    });
    // Left with a country typed in full, or with the only one that fits: taken. Emptied: no country. Anything else: the one before.
    field.addEventListener('blur', () => {
        if (typed) {
            const wanted = plain(field.value);
            const found = wanted === '' ? options.filter((o) => o.value === '') : matches();
            const exact = found.filter((o) => wanted === '' || o.name === wanted || o.code === wanted);
            choose((exact.length === 1 ? exact : found.length === 1 ? found : [select])[0]);
        }
    });
    select.addEventListener('change', showChosen);
    select.addEventListener('focus', () => field.focus()); // e.g. the first field with a message
    select.form?.addEventListener('reset', () => setTimeout(showChosen));

    if (select.id) { // a <label for> belongs to the visible field
        document.querySelectorAll(`label[for="${select.id}"]`).forEach((label) => label.setAttribute('for', `${select.id}-search`));
        field.id = `${select.id}-search`;
    }
    select.classList.add('suggestions-source');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    select.before(field);
    showChosen();
    shown.push(() => typed || showChosen());
}

document.querySelectorAll('select[data-country]').forEach(wire);
// The browser fills in a page again when somebody comes back to it. Only the text follows: nobody chose a country, and "pageshow" also
// comes when the page is opened.
window.addEventListener('pageshow', () => shown.forEach((show) => show()));
