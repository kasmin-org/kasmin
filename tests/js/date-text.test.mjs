// node --test tests/js: the date field of the browser reads dates as the server does (tests/Unit/DateTextTest.php).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { parseDate, parseTime, showDate } from '../../resources/js/date-text.js';

const cases = JSON.parse(readFileSync(new URL('../Fixtures/date-texts.json', import.meta.url), 'utf8'));

test('dates', () => cases.dates.forEach(([text, date]) => assert.equal(parseDate(text, { today: cases.today }), date, text)));
test('dates in the past', () => cases.past.forEach(([text, date]) => assert.equal(parseDate(text, { past: true, today: cases.today }), date, text)));
test('times', () => cases.times.forEach(([text, time]) => assert.equal(parseTime(text), time, text)));
test('shown', () => {
    assert.equal(showDate('2026-12-18'), '18.12.2026');
    assert.equal(showDate('2026-12-18 10:00:00', '/'), '18/12/2026');
    assert.equal(showDate(null), '');
});
