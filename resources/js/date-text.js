/*
 * A date as people type it (N11, 33). The server reads the same texts (App\Support\Input\DateText); both are tested with
 * tests/Fixtures/date-texts.json.
 *
 *   18.12.2026   18.12.26   18/12/2026   18-12-2026   18 12 2026   18122026   181226   2026-12-18
 *
 * Always the day first (also in English), only the form 2026-12-18 begins with the year. A year of two digits is in this
 * century; for a date in the past (a birth date) it is the last one that is not in the future: 3.5.48 is 1948.
 */
const pad = (n) => String(n).padStart(2, '0');

const iso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

/** Copied texts bring other spaces (no-break, narrow) and characters nobody sees (zero width): spaces are spaces, the rest goes. */
const plain = (text) => String(text ?? '').replace(/[\u200B-\u200F\u2060\uFEFF]+/g, '').replace(/\s/g, ' ').trim();

/** "2026-12-18", or null when the text is no date. */
export function parseDate(text, { past = false, today = iso(new Date()) } = {}) {
    const value = plain(text).replace(/\.$/, '');
    let year, month, day;
    let match = value.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
    if (match) {
        [, year, month, day] = match;
    } else {
        match = value.match(/^(\d{1,2})\s*[./ -]\s*(\d{1,2})\s*[./ -]\s*(\d{4}|\d{2})$/) ?? value.match(/^(\d{2})(\d{2})(\d{4}|\d{2})$/);
        if (! match) {
            return null;
        }
        [, day, month, year] = match;
    }
    let full = Number(year);
    if (year.length === 2) {
        full += 2000;
        if (past && `${full}-${pad(Number(month))}-${pad(Number(day))}` > today) {
            full -= 100;
        }
    }
    const date = new Date(full, Number(month) - 1, Number(day));
    const real = date.getFullYear() === full && date.getMonth() === Number(month) - 1 && date.getDate() === Number(day);

    return real && full >= 1900 && full < 2200 ? iso(date) : null;
}

/** "14:30" from 14:30, 14.30, 1430, 930 or 14; null when the text is no time. */
export function parseTime(text) {
    const match = plain(text).match(/^(\d{1,2})(?:\s*[:. ]?\s*(\d{2}))?$/);
    const hours = Number(match?.[1]);
    const minutes = Number(match?.[2] ?? 0);

    return match && hours < 24 && minutes < 60 ? `${pad(hours)}:${pad(minutes)}` : null;
}

/** "2026-12-18" as it is shown: 18.12.2026, in English 18/12/2026. */
export function showDate(value, separator = '.') {
    const match = String(value ?? '').match(/^(\d{4})-(\d{2})-(\d{2})/);

    return match ? [match[3], match[2], match[1]].join(separator) : '';
}
