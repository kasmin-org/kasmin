/*
 * Postal code ↔ place in every address (portal, public forms, administration). A complete postal code fills in its place, or offers its
 * places when there are several; the beginning of a place offers the postal codes. Only an offer: what somebody typed is never changed
 * without a choice, and any other value can be entered. Kasmin itself answers (PlacesController), from lists on its own server.
 *
 * The fields carry data-place (App\Support\Places\PlaceFields): "code", "city", or "lines" for an address in one text field.
 */
import { Suggestions, announce, describe } from './suggestions.js';

const WAIT = 200; // milliseconds without a key before the server is asked
const lists = new WeakMap();
const filled = new WeakMap(); // the place the script itself put into a field, without a choice
const watched = new WeakSet();
const answers = new Map();

const setup = (field) => JSON.parse(field.dataset.placeSetup);
const partner = (field, role) => {
    for (let around = field.parentElement; around; around = around.parentElement) {
        const found = around.querySelector(`[data-place="${role}"]`);
        if (found) {
            return found;
        }
    }
    return null;
};

/** The Livewire component of a form of the administration. */
const component = (field) => window.Livewire?.find(field.closest('[wire\\:id]')?.getAttribute('wire:id'));

/** The country chosen in the form, or the one the address is in without that field (App\Support\Places\PlaceFields). */
function country(field) {
    const { country: path, own } = setup(field);
    let chosen;
    if (path) {
        chosen = component(field)?.get(path);
    } else {
        chosen = field.form?.elements.country?.value;
    }
    return chosen || own;
}

async function ask(field, query) {
    const url = `${setup(field).url}?${new URLSearchParams(query)}`;
    if (!answers.has(url)) {
        const answer = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'omit' }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
        if (!answer) {
            return { data: [] };
        }
        answers.set(url, answer);
    }
    return answers.get(url);
}

let writing = false; // the script itself, nobody types

/** Writes into a field so that Livewire and the page notice it. */
function write(field, value) {
    field.value = value;
    writing = true;
    field.dispatchEvent(new Event('input', { bubbles: true }));
    writing = false;
    field.dispatchEvent(new Event('change', { bubbles: true }));
    if (document.activeElement !== field) {
        field.dispatchEvent(new Event('blur'));
    }
}

const same = (a, b) => a.trim().toLowerCase() === b.trim().toLowerCase();

function choose(field, { value: { postal_code: code, city } }) {
    if (field.dataset.place === 'lines') {
        const { start, end } = line(field);
        field.setRangeText(`${code} ${city}`, start, end, 'end');
        write(field, field.value);
        return;
    }
    for (const [role, value] of [['code', code], ['city', city]]) {
        const target = field.dataset.place === role ? field : partner(field, role);
        if (target && target.value !== value) {
            write(target, value);
        }
        if (target) {
            filled.delete(target); // chosen: from now on like typed
        }
    }
}

function offer(field, answer) {
    const { texts } = setup(field);
    if (document.activeElement !== field) { // left meanwhile, or filled in by the browser
        return;
    }
    lists.get(field).show(answer.data.map((place) => ({ text: `${place.postal_code} ${place.city}`, value: place })), { note: answer.source });
    announce(texts.count.replace(':count', answer.data.length));
}

/** The postal code that is typed in the current line of an address, and where it stands. */
function line(field) {
    const start = field.value.lastIndexOf('\n', field.selectionStart - 1) + 1;
    const next = field.value.indexOf('\n', start);
    const end = next < 0 ? field.value.length : next;
    return { start, end, code: field.value.slice(start, end).trim() };
}

async function look(field) {
    const role = field.dataset.place;
    const { countries, texts } = setup(field);
    const land = country(field);
    const digits = countries[land];
    const typed = role === 'lines' ? line(field).code : field.value.trim();
    if (!digits || (role === 'city' ? typed.length < 2 : !(typed.length === digits && /^\d+$/.test(typed)))) {
        return;
    }
    const code = role === 'city' ? partner(field, 'code')?.value.trim() ?? '' : typed;
    const answer = await ask(field, role === 'city' ? { country: land, place: typed, code } : { country: land, code });
    if ((role === 'lines' ? line(field).code : field.value.trim()) !== typed || answer.data.length === 0) {
        return;
    }
    if (role === 'lines') {
        offer(field, answer);
    } else if (role === 'city') {
        if (!(answer.data.length === 1 && same(answer.data[0].city, typed) && answer.data[0].postal_code === code)) {
            offer(field, answer);
        }
    } else {
        const city = partner(field, 'city');
        const own = city && city.value.trim() !== '' && filled.get(city) !== city.value; // typed or stored: never changed without a choice
        if (!city || answer.data.some((place) => same(place.city, city.value))) {
            return;
        }
        if (answer.data.length === 1 && !own) {
            filled.set(city, answer.data[0].city);
            write(city, answer.data[0].city);
            announce(texts.filled.replace(':city', answer.data[0].city));
        } else {
            if (!own && city.value !== '') {
                write(city, ''); // the place of the postal code before
            }
            offer(field, answer);
        }
    }
}

/** Another country: the place that came with the postal code goes with it, one that was typed or chosen stays. */
async function countryChanged(field) {
    const city = partner(field, 'city');
    const [code, land] = [field.value.trim(), country(field)];
    if (!city || code === '' || (city.value.trim() !== '' && filled.get(city) !== city.value)) {
        return;
    }
    const answer = setup(field).countries[land] === code.length ? await ask(field, { country: land, code }) : { data: [] };
    if (field.value.trim() !== code || country(field) !== land || (city.value.trim() !== '' && filled.get(city) !== city.value)
        || answer.data.some((place) => same(place.city, city.value))) {
        return;
    }
    const place = answer.data.length === 1 ? answer.data[0].city : '';
    if (place !== city.value) {
        filled.set(city, place);
        write(city, place);
        if (place !== '') {
            announce(setup(field).texts.filled.replace(':city', place));
        }
    }
}

function ready(field) {
    if (field.getAttribute('aria-autocomplete') !== 'list') { // also after Livewire has drawn the page again
        describe(field);
    }
    // The country of the administration is no field of the page but a value of Livewire, which starts after this script.
    if (field.dataset.place === 'code' && setup(field).country && !watched.has(field) && component(field)) {
        watched.add(field);
        component(field).$watch(setup(field).country, () => field.isConnected && countryChanged(field));
    }
    if (!lists.has(field)) {
        lists.set(field, new Suggestions(field, { label: setup(field).texts.list, choose: (entry) => choose(field, entry) }));
    }
}

const places = (event) => (event.target instanceof Element && event.target.matches('[data-place]') ? event.target : null);
let timer;
document.addEventListener('focusin', (event) => places(event) && ready(places(event)));
document.addEventListener('input', (event) => {
    const field = places(event);
    if (!field || writing) {
        return;
    }
    ready(field);
    lists.get(field).close();
    clearTimeout(timer);
    timer = setTimeout(() => look(field), WAIT);
});
document.addEventListener('change', (event) => {
    if (event.target instanceof Element && event.target.matches('select[name="country"]')) {
        event.target.form?.querySelectorAll('[data-place="code"]').forEach(countryChanged);
    }
});
document.querySelectorAll('[data-place]').forEach(ready);
