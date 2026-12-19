import assert from 'node:assert/strict';
import { test } from 'node:test';
import { findTemplates } from '../public/assets/template-search.mjs';

const catalog = (...names) => Object.freeze(names.map((description, i) =>
    Object.freeze({ description, quantity: i + 1 })));

test('exact, prefix and substring matches keep catalog order and item references', () => {
    const items = catalog('DMX-Kabel', 'Kabel 10 m', 'XLR-Kabel', 'Kabel', 'Kabel 5 m');
    const matches = findTemplates(items, ' KABEL ');
    assert.deepEqual(matches, [items[3], items[1], items[4], items[0], items[2]]);
    for (const item of matches) assert.ok(items.includes(item));
});

test('German spelling variants, hyphens and spaces match during typing', () => {
    const items = catalog('Kaltgerätekabel', 'USB-Kabel', 'XLR-Kabel', 'powerCON TRUE1 Einspeisung');
    for (const text of ['kaltgerate', 'KALTGERÄTE', 'kaltgeraete', 'gera\u0308te', 'geräte-kab']) {
        assert.deepEqual(findTemplates(items, text), [items[0]]);
    }
    assert.deepEqual(findTemplates(items, 'usb'), [items[1]]);
    assert.deepEqual(findTemplates(items, 'XLR  Kabel'), [items[2]]);
    assert.deepEqual(findTemplates(items, 'xlr‑ka'), [items[2]]);
    assert.deepEqual(findTemplates(items, 'ue1'), [items[3]]);
});

test('empty search lists the whole catalog, unmatched input stays free text', () => {
    const items = catalog('Kabel', 'Adapter');
    assert.deepEqual(findTemplates(items, '  '), items);
    assert.deepEqual(findTemplates(items, 'Kein Treffer'), []);
    assert.deepEqual(findTemplates(items, '-'), []);
    assert.deepEqual(findTemplates([], 'kabel'), []);
});
