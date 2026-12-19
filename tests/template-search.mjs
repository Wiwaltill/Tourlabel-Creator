import assert from 'node:assert/strict';
import { test } from 'node:test';
import { categorySuggestions, findTemplates, suggestionItems } from '../public/assets/template-search.mjs';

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

test('duplicate descriptions retain the template quantity and never copy case quantities', () => {
    const templates = catalog('Adapter', 'Kabel für Ton');
    const items = suggestionItems(templates, [
        { archived: false, items: catalog('  KABEL fu\u0308r   Ton ', 'Kabel für Licht') },
        { archived: false, items: catalog('kabel   für LICHT') },
    ]);
    assert.deepEqual(items, [...templates, { description: 'Kabel für Licht' }]);
    assert.deepEqual(findTemplates(items, 'fuer'), [templates[1], { description: 'Kabel für Licht' }]);
});

test('suggestions follow saved cases and ignore archived cases and blank descriptions', () => {
    const active = { archived: false, items: [{ description: 'Messgerät', quantity: null }] };
    const cases = [active, { archived: true, items: catalog('Altgerät') }, { archived: false, items: catalog('', '  ') }];
    assert.deepEqual(suggestionItems([], cases), [{ description: 'Messgerät' }]);
    active.items = catalog('Mikrofon');
    assert.deepEqual(suggestionItems([], cases), [{ description: 'Mikrofon' }]);
    active.archived = true;
    assert.deepEqual(suggestionItems([], cases), []);
});

test('active categories are sorted and retain the first spelling of equivalent names', () => {
    const cases = ['Ton', '  Bühne links  ', 'BU\u0308HNE   LINKS', '', '  ', 'Licht']
        .map(category => ({ category, archived: false }));
    cases.push({ category: 'Archiv', archived: true });
    assert.deepEqual(categorySuggestions(cases), [
        { description: 'Bühne links' }, { description: 'Licht' }, { description: 'Ton' },
    ]);
    assert.deepEqual(categorySuggestions(cases, true), [{ description: 'Archiv' }]);
});

test('category search picks up newly saved names and German spelling variants', () => {
    const cases = [{ category: 'Ton', archived: false }];
    assert.deepEqual(findTemplates(categorySuggestions(cases), 'bueh'), []);
    cases.push({ category: 'Bühnentechnik', archived: false });
    assert.deepEqual(findTemplates(categorySuggestions(cases), 'bueh'), [{ description: 'Bühnentechnik' }]);
    cases[1].category = 'Video';
    assert.deepEqual(findTemplates(categorySuggestions(cases), 'bueh'), []);
});
