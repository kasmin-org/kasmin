// node --test tests/js: the field for a code reads what is typed as the server does (tests/Unit/Auth/Base32HTest.php).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { digits, format, read, typed } from '../../resources/js/code-text.js';

const cases = JSON.parse(readFileSync(new URL('../Fixtures/typed-codes.json', import.meta.url), 'utf8'));

test('codes', () => cases.codes.forEach(([text, code]) => assert.equal(read(text), code, text)));
test('no code', () => cases.none.forEach((text) => assert.equal(read(text), null, text)));
test('shown', () => {
    assert.equal(format('K7M2QX'), 'K7M-2QX');
    assert.equal(format('K7M'), 'K7M');
    assert.equal(format('K7M', true), 'K7M-');
    assert.equal(digits('ß o ı'), '0');
});

/** Types a text key by key at the end of the field. */
const type = (text) => [...text].reduce((shown, key) => typed(shown, shown + key, shown.length + 1, 'insertText').text, '');

test('typing', () => {
    assert.equal(type('k7m2qx'), 'K7M-2QX');
    assert.equal(type('k7m-2qx'), 'K7M-2QX');
    assert.equal(type('k7m 2qx'), 'K7M-2QX');
    assert.equal(type('oisu!?ä'), '015-V');
    assert.equal(type('k7m2qxab'), 'K7M-2QX');
});
test('the caret stays where somebody types', () => {
    assert.deepEqual(typed('K7', 'K7M', 3, 'insertText'), { text: 'K7M-', caret: 4 });
    assert.deepEqual(typed('K7-2', 'KA7-2', 2, 'insertText'), { text: 'KA7-2', caret: 2 });
    assert.deepEqual(typed('K7M-2QX', 'K7AM-2QX', 3, 'insertText'), { text: 'K7M-2QX', caret: 2 });
});
test('deleting', () => {
    assert.deepEqual(typed('K7M-2QX', 'K7M-2Q', 6, 'deleteContentBackward'), { text: 'K7M-2Q', caret: 6 });
    assert.deepEqual(typed('K7M-2', 'K7M-', 4, 'deleteContentBackward'), { text: 'K7M', caret: 3 });
    assert.deepEqual(typed('K7M-', 'K7M', 3, 'deleteContentBackward'), { text: 'K7M', caret: 3 });
    assert.deepEqual(typed('K7M-2QX', 'K7M2QX', 3, 'deleteContentBackward'), { text: 'K7M-2QX', caret: 3 });
    assert.deepEqual(typed('K7M-2QX', 'K7M2QX', 3, 'deleteContentForward'), { text: 'K7M-2QX', caret: 4 });
    assert.deepEqual(typed('K7M-2QX', '', 0, 'deleteContentBackward'), { text: '', caret: 0 });
    assert.deepEqual(typed('not a code', 'not a cod', 9, 'deleteContentBackward'), { text: 'not a cod', caret: 9 });
});
