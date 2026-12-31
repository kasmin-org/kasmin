// node --test tests/js: what is said about a new password while it is typed.
import assert from 'node:assert/strict';
import test from 'node:test';
import { first, second } from '../../resources/js/password-text.js';

const limits = { min: 12, max: 200 };

test('the password', () => {
    assert.deepEqual(first('', limits), { state: 'empty' });
    assert.deepEqual(first('seven c', limits), { state: 'short', missing: 5 });
    assert.deepEqual(first('correct horse', limits), { state: 'ok' });
    assert.deepEqual(first('🐎'.repeat(11), limits), { state: 'short', missing: 1 });
    assert.deepEqual(first(' '.repeat(12), limits), { state: 'ok' });
    assert.deepEqual(first('x'.repeat(201), limits), { state: 'long' });
});
test('the repetition is wrong only once it differs, not while it is shorter', () => {
    assert.equal(second('correct horse', ''), 'empty');
    assert.equal(second('correct horse', 'corr'), 'part');
    assert.equal(second('correct horse', 'corx'), 'different');
    assert.equal(second('correct horse', 'correct horse '), 'different');
    assert.equal(second('correct horse', 'correct horse'), 'ok');
});
