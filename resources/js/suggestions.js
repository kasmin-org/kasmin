/*
 * The list below a text field that offers what may be meant (the countries, a postal code with its places). The focus stays in the field:
 * arrow keys move in the list, Enter takes the marked entry, Escape closes; screen readers follow with aria-activedescendant.
 * Used by country-select.js and places.js; styles: resources/css/suggestions.css.
 */

/** Lower case without umlauts and accents, "oe" like "ö": found however somebody types it. */
export const plain = (text) => String(text).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ß/g, 'ss')
    .replace(/([aou])e/g, '$1').replace(/[.'’()/-]/g, ' ').replace(/ +/g, ' ').trim();

let number = 0;
let status;

/** Said by screen readers without moving the focus. */
export function announce(text) {
    if (!status?.isConnected) {
        status = Object.assign(document.createElement('div'), { className: 'suggestions-status' });
        status.setAttribute('role', 'status');
        document.body.append(status);
    }
    status.textContent = text;
}

/**
 * The attributes of the field: it says that it has a list. A text of several lines stays a text field, as ARIA wants it.
 */
export function describe(field) {
    if (field.tagName !== 'TEXTAREA') {
        field.setAttribute('role', 'combobox');
        field.setAttribute('aria-expanded', 'false');
    }
    field.setAttribute('aria-autocomplete', 'list');
}

/** One list of a field. entries: [{ text, value, chosen, line }] – line: a line above it. */
export class Suggestions {
    constructor(field, { label, choose }) {
        Object.assign(this, { field, label, choose, entries: [], active: -1, box: null });
        field.addEventListener('keydown', (event) => this.key(event));
        field.addEventListener('blur', () => this.close());
    }

    get open() {
        return this.box !== null;
    }

    show(entries, { active = -1, note = '' } = {}) {
        this.close();
        // Not inside the <label>: the list would become part of the name of the field.
        const host = this.field.closest('.fi-fo-field') ?? this.field.closest('label')?.parentElement ?? this.field.parentElement;
        this.entries = entries;
        this.box = Object.assign(document.createElement('div'), { className: 'suggestions' });
        this.box.setAttribute('wire:ignore', '');
        const list = Object.assign(document.createElement('ul'), { id: `suggestions-${++number}` });
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', this.label);
        list.append(...entries.map((entry, i) => {
            const item = Object.assign(document.createElement('li'), { id: `${list.id}-${i}`, textContent: entry.text });
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', entry.chosen ? 'true' : 'false');
            item.classList.toggle('suggestions-line', entry.line === true);
            item.addEventListener('click', () => this.take(i));
            return item;
        }));
        this.box.append(list);
        if (note) {
            this.box.append(Object.assign(document.createElement('p'), { textContent: note }));
        }
        this.box.addEventListener('mousedown', (event) => event.preventDefault()); // the focus stays in the field
        if (getComputedStyle(host).position === 'static') {
            host.style.position = 'relative';
        }
        host.append(this.box);
        this.place(host);
        this.field.setAttribute('aria-controls', list.id);
        if (this.field.tagName !== 'TEXTAREA') {
            this.field.setAttribute('aria-expanded', 'true');
        }
        this.mark(active);
    }

    /** Below the field, above it where there is no room. */
    place(host) {
        const [field, around] = [this.field.getBoundingClientRect(), host.getBoundingClientRect()];
        const below = window.innerHeight - field.bottom;
        this.box.style.left = `${field.left - around.left}px`;
        this.box.style.minWidth = `${field.width}px`;
        this.box.style.maxWidth = `${Math.max(field.width, Math.min(384, document.documentElement.clientWidth - field.left - 16))}px`;
        if (below < Math.min(this.box.offsetHeight, 256) && field.top > below) {
            this.box.style.bottom = `${around.bottom - field.top + 4}px`;
        } else {
            this.box.style.top = `${field.bottom - around.top + 4}px`;
        }
    }

    mark(index) {
        const items = this.box.querySelectorAll('[role=option]');
        items[this.active]?.removeAttribute('data-active');
        this.active = index;
        const item = items[index];
        item?.setAttribute('data-active', '');
        if (item) {
            this.field.setAttribute('aria-activedescendant', item.id);
            const list = item.parentElement;
            list.scrollTop = Math.min(item.offsetTop, Math.max(list.scrollTop, item.offsetTop + item.offsetHeight - list.clientHeight));
        } else {
            this.field.removeAttribute('aria-activedescendant');
        }
    }

    key(event) {
        if (!this.open || event.isComposing) {
            return;
        }
        const count = this.entries.length;
        if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && count > 0) {
            event.preventDefault();
            this.mark(event.key === 'ArrowDown' ? (this.active + 1) % count : (this.active <= 0 ? count : this.active) - 1);
        } else if (event.key === 'Enter' && this.active >= 0) {
            event.preventDefault();
            this.take(this.active);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation(); // the dialog around the field stays open
            this.close();
        }
    }

    take(index) {
        const entry = this.entries[index];
        this.close();
        this.choose(entry);
    }

    close() {
        this.box?.remove();
        this.box = null;
        this.active = -1;
        this.field.removeAttribute('aria-controls');
        this.field.removeAttribute('aria-activedescendant');
        if (this.field.getAttribute('role') === 'combobox') {
            this.field.setAttribute('aria-expanded', 'false');
        }
    }
}
