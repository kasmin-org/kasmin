// node --test tests/js: what the browser says about a field when it is left. The server checks the same texts (tests/Unit/FieldChecksFixtureTest.php).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { message, partners, plain, problem } from '../../resources/js/field-rules.js';

const fixtures = JSON.parse(readFileSync(new URL('../Fixtures/field-checks.json', import.meta.url)));
for (const [name, { right, wrong }] of Object.entries(fixtures)) {
    test(name, () => {
        right.forEach((value) => assert.equal(problem(value, [[name]]), null, value));
        wrong.forEach((value) => assert.deepEqual(problem(value, [[name]]), [name], value));
        assert.equal(problem('  ', [[name]]), null, 'empty is right');
    });
}
const fails = (value, checks, about) => problem(value, checks, about)?.[0] ?? null;

test('an empty field is wrong only when it is required', () => {
    assert.equal(fails('', [['required'], ['min', '12']]), 'required');
    assert.equal(fails('', [['min', '12']]), null);
    assert.equal(fails('   ', [['required']]), 'required');
    const other = (values) => ({ other: (path) => values[path] ?? '' });
    assert.equal(fails('', [['required_with', ['@name']]], other({ name: 'Kim' })), 'required_with');
    assert.equal(fails('', [['required_with', ['@name']]], other({})), null);
});
test('numbers are compared as numbers, texts by their length', () => {
    assert.equal(fails('9', [['numeric'], ['min', '10']]), 'min');
    assert.equal(fails('100', [['numeric'], ['max', '20']]), 'max');
    assert.equal(fails('1.5', [['numeric'], ['integer']]), 'integer');
    assert.equal(fails('🐎'.repeat(11), [['min', '12']]), 'min');
    assert.equal(fails('correct horse', [['min', '12']]), null);
    assert.equal(fails('', [['numeric']], { readable: false }), 'numeric', 'letters in a field for numbers give an empty value');
});
test('pairs', () => {
    const about = { other: (path) => ({ from: '10', none: '', starts: '2027-07-05 09:00', day: '2027-07-05' })[path] ?? '' };
    assert.equal(fails('8', [['numeric'], ['not_below', '@from']], about), 'not_below');
    assert.equal(fails('10', [['numeric'], ['not_below', '@from']], about), null);
    assert.equal(fails('8', [['numeric'], ['not_below', '@none']], about), null);
    assert.equal(fails('2027-07-05 08:59', [['after_or_equal', '@starts']], about), 'after_or_equal');
    assert.equal(fails('2027-07-05 09:00', [['after_or_equal', '@starts']], about), null);
    assert.equal(fails('2027-07-05 09:00', [['after', '@starts']], about), 'after');
    assert.equal(fails('2027-07-05', [['after_or_equal', '@day']], about), null);
    assert.equal(fails('2027-07-04', [['after_or_equal', '@none']], about), null, 'nothing to compare with');
    assert.equal(fails('2027-01-02', [['before_or_equal', '2027-01-01']]), 'before_or_equal');
    assert.deepEqual(partners([['required'], ['after', '@starts'], ['required_with', ['@a', '@b']], ['min', '3']]), ['starts', 'a', 'b']);
});
test('what is stored is never complained about, also when it is typed in again', () => {
    const other = (path) => ({ from: '14', changed: '15' })[path] ?? '';
    assert.equal(fails('0664 (abends)', [['phone', null, '', ['0664 (abends)']]]), null);
    assert.equal(fails('0664 (morgens)', [['phone', null, '', ['0664 (abends)']]]), 'phone');
    assert.equal(fails('8', [['numeric'], ['not_below', '@from', '', [14, 8]]], { other }), null);
    assert.equal(fails('9', [['numeric'], ['not_below', '@from', '', [14, 8]]], { other }), 'not_below');
    assert.equal(fails('8', [['numeric'], ['not_below', '@changed', '', [14, 8]]], { other }), 'not_below');
});
test('days are a pair as well, and copied signs are read as the ordinary ones', () => {
    assert.equal(fails('2027-01-01', [['not_below', '@from']], { other: () => '2027-01-02' }), 'not_below');
    assert.equal(fails('2027-01-02', [['not_below', '@from']], { other: () => '2027-01-02' }), null);
    assert.equal(plain('\u202a+43\u00a0664\u2013123\u202c '), '+43 664-123');
});
test('a pattern of the server', () => {
    assert.equal(fails('7:00', [['regex', ['^([01]\\d|2[0-3]):[0-5]\\d$', '']]]), 'regex');
    assert.equal(fails('07:00', [['regex', ['^([01]\\d|2[0-3]):[0-5]\\d$', '']]]), null);
    assert.equal(fails('x', [['regex', ['(', '']]]), null, 'one the browser cannot read says nothing');
});
test('the message', () => {
    const texts = { required: 'Das Feld :attribute ist ein Pflichtfeld.', 'min.string': ':attribute: mindestens :min Zeichen', 'min.numeric': ':attribute: mindestens :min', after: ':attribute nach :date' };
    const about = { name: 'Passphrase', value: 'x', showDate: (text) => text.split('-').reverse().join('.'), nameOf: () => 'Beginn' };
    assert.equal(message(['required'], texts, about), 'Das Feld Passphrase ist ein Pflichtfeld.');
    assert.equal(message(['min', '12'], texts, about), 'Passphrase: mindestens 12 Zeichen');
    assert.equal(message(['min', '12'], texts, { ...about, numeric: true }), 'Passphrase: mindestens 12');
    assert.equal(message(['after', '2027-01-01'], texts, about), 'Passphrase nach 01.01.2027');
    assert.equal(message(['after', '@starts'], texts, about), 'Passphrase nach Beginn');
    assert.equal(message(['phone', null, 'Nur Ziffern.'], texts, about), 'Nur Ziffern.');
});
