// Reads the codes of the mails (six digits of Base32H, shown as K7M-2QX) as the server does: App\Support\Auth\Base32H. Both are checked with
// tests/Fixtures/typed-codes.json.
export const LENGTH = 6;
const DIGITS = '0123456789ABCDEFGHJKLMNPQRTVWXYZ';
const ALIASES = { O: '0', I: '1', S: '5', U: 'V' };

/** The digits of a text: capitals, O as 0, I as 1, S as 5, U as V, everything else left out. */
export function digits(text) {
    return [...text].map((char) => (/^[a-z]$/.test(char) ? char.toUpperCase() : char)).map((char) => ALIASES[char] ?? char)
        .filter((char) => DIGITS.includes(char)).join('');
}

/** Groups of three, joined by a hyphen. While somebody types, the hyphen comes with the third digit. */
export function format(code, typing = false) {
    return code.length > 3 || (typing && code.length === 3) ? code.slice(0, 3) + '-' + code.slice(3) : code;
}

const digit = '[' + DIGITS + ']';
const IN_TEXT = [
    `${digit}{3}[-\\u2010-\\u2014\\u2212]${digit}{3}`, '[A-Za-z0-9]{3}[-\\u2010-\\u2014\\u2212][A-Za-z0-9]{3}', `(?=[A-Z]*[0-9])${digit}{6}`, `${digit}{3} ${digit}{3}`,
].map((pattern) => new RegExp('(?:^|[^A-Za-z0-9-])(' + pattern + ')(?![A-Za-z0-9-])', 'gu')); // no lookbehind: Safari before 16.4 does not know it

/** The code in what was typed or pasted, or null: from a longer text only one that stands there unmistakably. */
export function read(text) {
    const all = digits(text);
    if (all.length <= LENGTH || text.length > 2000) {
        return all.length === LENGTH ? all : null;
    }
    for (const pattern of IN_TEXT) {
        const codes = new Set([...text.matchAll(pattern)].map((found) => digits(found[1])));
        if (codes.size > 0) {
            return codes.size === 1 ? [...codes][0] : null;
        }
    }

    return null;
}

/**
 * What the field shows after a key: { text, caret }. $before is what it showed, $value and $caret what the browser made of it. A seventh digit is
 * refused, the field stays as it was.
 */
export function typed(before, value, caret, type = '') {
    const all = digits(value);
    if (all.length > LENGTH) {
        const added = value.length - before.length;
        if (added < 0) {
            return { text: value, caret }; // the server gave back a longer text, and somebody is deleting it
        }

        return { text: before, caret: Math.max(0, Math.min(before.length, caret - added)) };
    }
    const deleted = type.startsWith('delete');
    const text = format(all, !deleted);
    const left = digits(value.slice(0, caret)).length;
    const overHyphen = left > 3 || (left === 3 && text.length > 3 && (!deleted || (type === 'deleteContentForward' && digits(before) === all)));

    return { text, caret: left + (overHyphen ? 1 : 0) };
}
