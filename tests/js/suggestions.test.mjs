// node --test tests/js: a country is found however somebody types its name.
import assert from 'node:assert/strict';
import test from 'node:test';
import { plain } from '../../resources/js/suggestions.js';

test('umlauts, accents and signs make no difference', () => {
    for (const [name, typed] of [['Österreich', 'öst'], ['Österreich', 'oest'], ['Österreich', 'OST'], ['Côte d’Ivoire', "cote d'iv"], ['Ålandinseln', 'aland'], ['St. Lucia', 'st lu'], ['Großbritannien', 'grossb']]) {
        assert.ok(plain(name).startsWith(plain(typed)), `${typed} finds ${name}`);
    }
    assert.ok(!plain('Costa Rica').startsWith(plain('öst')));
});
