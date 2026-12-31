// Whether what was typed into a field can be right. No page here, so that node can check it (tests/js/field-rules.test.mjs); the server checks the
// same again (App\Support\Input\BrowserCheck and Laravel's rules), both are tested with tests/Fixtures/field-checks.json. Where a browser cannot be
// sure it says nothing: better a message only after saving than one about something that is right.

/**
 * A copied number with ordinary signs, as the server reads it (App\Support\Input\PlainText): no marks nobody sees, a space for every kind of space, a hyphen for
 * every dash.
 */
export const plain = (text) => text.replace(/\p{Cf}+/gu, '').replace(/[\p{Z}\s]/gu, ' ').replace(/[\u2010-\u2015\u2212\uFE58\uFE63\uFF0D]/g, '-').trim();

const digitsOfIban = (iban) => [...iban.slice(4) + iban.slice(0, 4)].map((c) => (/\d/.test(c) ? c : String(c.charCodeAt(0) - 55))).join('');
const together = (text) => plain(text).replace(/ /g, '').toUpperCase();
/** "2026-12-18 14:00" of a day alone too, so that days and times compare as texts. */
const moment = (text) => (text.replace('T', ' ') + (text.length <= 10 ? ' 00:00' : '')).slice(0, 16);
const DAY = /^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2})?/;
const NUMBER = /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i;

/** The order of two days or times; $other is a day or "@path" of a field. An empty or unreadable one is no reason to complain. */
const days = (value, other, right) => {
    const second = String(other ?? '');

    return !DAY.test(value) || !DAY.test(second) || right(moment(value), moment(second));
};

/** name => whether the value is right. $param: what the check needs to know, "@path" replaced by the value of that field. */
const CHECKS = {
    email: (value) => /^[^@\s,;:()<>[\]"\\]+@[^@\s,;:()<>[\]"\\_]+\.[^@\s.,;:()<>[\]"\\_]{2,}$/u.test(value) && !/^\.|\.\.|\.@|@[.-]/.test(value),
    phone: (value) => /^(?=.*\d)\(?\+?[\d /().-]+$/.test(plain(value)) && plain(value).length <= 40,
    iban: (value) => {
        const iban = together(value);

        return /^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/.test(iban) && [...digitsOfIban(iban)].reduce((rest, digit) => (rest * 10 + Number(digit)) % 97, 0) === 1;
    },
    bic: (value) => /^[A-Z0-9]{4}[A-Z]{2}[A-Z0-9]{2}([A-Z0-9]{3})?$/.test(together(value)),
    url: (value) => {
        try {
            return /^https?:\/\/[^\s/?#]/i.test(value) && !/\s/.test(value) && new URL(value).hostname !== '';
        } catch {
            return false;
        }
    },
    numeric: (value) => NUMBER.test(value),
    integer: (value) => /^[+-]?\d+$/.test(value),
    amount: (value) => !NUMBER.test(value) || /^-?\d+(\.\d{1,2}0*)?$/.test(value),
    min: (value, min, { numeric }) => (numeric ? !NUMBER.test(value) || Number(value) >= Number(min) : [...value].length >= Number(min)),
    max: (value, max, { numeric }) => (numeric ? !NUMBER.test(value) || Number(value) <= Number(max) : [...value].length <= Number(max)),
    not_below: (value, first) => (NUMBER.test(value) && NUMBER.test(String(first ?? '')) ? Number(value) >= Number(first) : days(value, first, (a, b) => a >= b)),
    date: (value, param, { readable }) => readable !== false,
    after: (value, other) => days(value, other, (a, b) => a > b),
    after_or_equal: (value, other) => days(value, other, (a, b) => a >= b),
    before: (value, other) => days(value, other, (a, b) => a < b),
    before_or_equal: (value, other) => days(value, other, (a, b) => a <= b),
    starts_with: (value, beginnings) => beginnings.some((beginning) => value.startsWith(beginning)),
    alpha_dash: (value) => /^[\p{L}\p{M}\p{N}_-]+$/u.test(value),
    regex: (value, [source, flags]) => {
        try {
            return new RegExp(source, flags).test(value);
        } catch {
            return true;
        }
    },
};
const same = (one, other) => plain(String(one ?? '')).toLowerCase() === plain(String(other ?? '')).toLowerCase() || (NUMBER.test(one) && NUMBER.test(other) && Number(one) === Number(other));
/** What is stored is never complained about, also when somebody types it in again: one of the values, or both of a pair. */
const isKept = (name, kept, value, other) => Array.isArray(kept) && (name === 'not_below' ? same(kept[0], other) && same(kept[1], value) : kept.some((one) => same(one, value)));
const filled = (value) => value !== null && value !== undefined && String(value).trim() !== '';

/**
 * The first check that fails, or null.
 *
 * $checks: [name, param, message, stored values that break it] each, as App\Filament\Support\FieldChecks writes them. $about: { numeric: compare as a number, readable: whether the
 * browser could read what stands there (a field for numbers with letters in it gives an empty value), other(path): the value of another field }
 */
export function problem(value, checks, about = {}) {
    const text = String(value ?? '').trim(), other = about.other ?? (() => '');
    const facts = { ...about, numeric: about.numeric ?? checks.some(([name]) => name === 'numeric' || name === 'integer') };
    if (about.readable === false) {
        return checks.find(([name]) => ['date', 'numeric', 'integer'].includes(name)) ?? null;
    }
    for (const check of checks) {
        const [name, param, , kept] = check, second = typeof param === 'string' && param[0] === '@' ? other(param.slice(1)) : param;
        if (name.startsWith('required')) {
            const others = Array.isArray(param) ? param.map((path) => filled(other(path.slice(1)))) : [];
            if (text === '' && (name === 'required' || others.some(Boolean))) {
                return check;
            }
        } else if (text !== '' && CHECKS[name] && !CHECKS[name](text, second, facts) && !isKept(name, kept, text, second)) {
            return check;
        }
    }

    return null;
}

/** The paths of the other fields a field is compared with. */
export const partners = (checks) => checks.flatMap(([, param]) => [param].flat()).filter((param) => typeof param === 'string' && param[0] === '@').map((param) => param.slice(1));

/**
 * What is said about a failed check: its own message, or the usual one with everything put in.
 *
 * $texts: name => text, "min.numeric" and "min.string" where they differ. $about: { name: of the field, value, numeric, showDate(text), nameOf(path), decimal: the sign in front of decimal places }
 */
export function message([name, param, own], texts, about) {
    const values = [param].flat().map((one) => (typeof one === 'string' && one[0] === '@' ? about.nameOf?.(one.slice(1)) ?? '' : String(one ?? '')));
    const date = DAY.test(values[0]) ? about.showDate(values[0]) : values[0];
    const number = values[0].replace('.', about.decimal ?? '.');
    const text = own ?? texts[`${name}.${about.numeric ? 'numeric' : 'string'}`] ?? texts[name] ?? '';
    const put = { attribute: about.name, min: number, max: number, date, values: values.join(' / '), value: about.value };

    return text.replace(/:(attribute|min|max|date|values|value)\b/g, (all, key) => put[key] ?? all);
}
