// What is to be said about a new password and its repetition while they are typed. No page here, so that node can check it (tests/js/password-text.test.mjs).

/** Characters as the server counts them. */
export const length = (text) => [...text].length;

/** The first field: "empty", "short" (with the number of characters missing), "long" or "ok". */
export function first(password, { min, max }) {
    const count = length(password);
    if (count === 0) {
        return { state: 'empty' };
    }

    return count < min ? { state: 'short', missing: min - count } : { state: count > max ? 'long' : 'ok' };
}

/** The repetition: "empty", "part" (right so far), "different" or "ok". */
export function second(password, repeated) {
    if (repeated === '') {
        return 'empty';
    }
    if (repeated === password) {
        return 'ok';
    }

    return password.startsWith(repeated) ? 'part' : 'different';
}
