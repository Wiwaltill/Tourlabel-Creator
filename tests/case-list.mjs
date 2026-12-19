import assert from 'node:assert/strict';
import { test } from 'node:test';
import { bulkPlan, caseList, duplicateCaseName, ownerKey, ownerOptions } from '../public/assets/case-list.mjs';

test('duplicates increment only the final number and preserve its padding and separators', () => {
    assert.equal(duplicateCaseName('Rack 7'), 'Rack 8');
    assert.equal(duplicateCaseName('Bühne 2 / Kabel-009   '), 'Bühne 2 / Kabel-010');
    assert.equal(duplicateCaseName('XLR099'), 'XLR100');
    assert.equal(duplicateCaseName('Case #99'), 'Case #100');
    assert.equal(duplicateCaseName('000'), '001');
    assert.equal(duplicateCaseName('Licht 9007199254740993'), 'Licht 9007199254740994');
});

test('duplicates pick the first gap after the source within the same series', () => {
    const rows = [
        { name: 'Kabel-013' }, { name: 'Kabel-010', printed: true },
        { name: 'Kabel-011', can_edit: false }, { name: 'Kabel-011' },
        { name: 'Rack-012' }, { name: 'Kabel 012' }, { name: 'Kabel-012 m' },
    ];
    assert.equal(duplicateCaseName('Kabel-009', rows), 'Kabel-012');
    assert.equal(duplicateCaseName('Kabel-007', rows), 'Kabel-008');
});

test('occupied numbers ignore case, extra spaces and padding while keeping the original formatting', () => {
    const rows = [{ name: '  BU\u0308HNE  2   Rack 10 ' }, { name: 'Bühne 2 Rack0011' }, { name: 'Bühne 3 Rack012' }];
    assert.equal(duplicateCaseName('Bühne 2 Rack009', rows), 'Bühne 2 Rack012');
    assert.equal(duplicateCaseName('099', [{ name: '100' }]), '101');
    assert.equal(duplicateCaseName('Licht 9007199254740992', [{ name: 'Licht 9007199254740993' }]), 'Licht 9007199254740994');
});

test('duplicates of names without a trailing number retain the copy suffix', () => {
    assert.equal(duplicateCaseName('Kabelbox  '), 'Kabelbox (Kopie)');
    assert.equal(duplicateCaseName('XLR 10 m'), 'XLR 10 m (Kopie)');
    assert.equal(duplicateCaseName('Rack', [{ name: 'Rack (Kopie)' }]), 'Rack (Kopie)');
});

test('duplicate names preserve the full suffix within the case input limit', () => {
    assert.equal(duplicateCaseName('A'.repeat(119) + '9'), 'A'.repeat(118) + '10');
    assert.equal(duplicateCaseName('A'.repeat(119) + '9', [{ name: 'A'.repeat(118) + '10' }]), 'A'.repeat(118) + '11');
    assert.equal(duplicateCaseName('B'.repeat(111) + '🎤 Box'), 'B'.repeat(111) + ' (Kopie)');
    assert.throws(() => duplicateCaseName('9'.repeat(120)), /120 Zeichen/);
});

const cases = Object.freeze([
    { id: 1, name: 'Rack 10', category: 'Ton', contents: 'XLR', printed: false, can_edit: true, can_manage: true, version: 9 },
    { id: 4, name: 'Rack 2', category: 'ton', contents: 'XLR', printed: true, can_edit: false, can_manage: false },
    { id: 7, name: 'Kabel', category: 'Licht', contents: 'DMX', printed: false, can_edit: true, can_manage: false },
    { id: 10, name: 'Rack 2', category: 'Ton', contents: 'Klinke', printed: false, can_edit: true, can_manage: true },
]);
const ids = items => items.map(item => item.id);

test('added order uses insertion IDs through edits and gaps, including selected subsets', () => {
    assert.deepEqual(ids(caseList(cases, 'newest')), [10, 7, 4, 1]);
    assert.deepEqual(ids(caseList(cases.slice().reverse(), 'oldest')), [1, 4, 7, 10]);
    assert.deepEqual(ids(caseList([cases[0], cases[2]], 'newest')), [7, 1]);
    assert.deepEqual(ids(cases), [1, 4, 7, 10]);
});

test('names use natural numeric order and break ties in insertion order', () => {
    assert.deepEqual(ids(caseList(cases, 'name')), [7, 4, 10, 1]);
    assert.deepEqual(ids(caseList(cases, 'name-desc')), [1, 4, 10, 7]);
});

test('status combines with category, search, owner and order', () => {
    const filters = { category: 'ton', status: 'unprinted' };
    assert.deepEqual(ids(caseList(cases, 'newest', filters)), [10, 1]);
    assert.deepEqual(ids(caseList(cases, 'newest', { ...filters, search: ' xlr ' })), [1]);
    assert.deepEqual(ids(caseList(cases, 'oldest', { status: 'printed', search: 'tON' })), [4]);
    assert.deepEqual(ids(caseList(cases, 'oldest', { status: 'printed', search: 'DMX' })), []);
    assert.deepEqual(ids(caseList(cases, 'oldest', { ...filters, owner: 'Firma', search: 'FIRMA' })), [1, 10]);
});

test('owner options include only represented names, preserving spelling and natural order', () => {
    const owner = 'KB Events';
    const rows = [
        { owner: ' Tour 10 ' }, { owner: 'Tour 2', owner_profile_id: 7 }, { owner: 'TOUR  2' },
        { owner: '' }, { owner: 'kb events' }, { owner: 'Bühne & "Ton" <Live>' },
    ];
    const options = ownerOptions(rows, owner);
    assert.deepEqual(options.map(option => option.label), ['Bühne & "Ton" <Live>', 'KB Events', 'Tour 2', 'Tour 10']);
    assert.deepEqual(options.map(option => option.value), [5, 3, 1, 0].map(i => ownerKey(rows[i], owner)));
    assert.ok(options.every(option => typeof option.value === 'string' && option.value.length > 0));
    assert.deepEqual(ownerOptions([], owner), []);
    assert.deepEqual(ownerOptions([rows[5]], owner), [options[0]]);
});

test('owner filter groups equivalent profile and manual names but excludes partial matches', () => {
    const owner = 'Tour';
    const rows = [
        { ...cases[0], owner: 'Tour Süd', owner_profile_id: 3 },
        { ...cases[1], owner: '  TOUR  Su\u0308d ' },
        { ...cases[2], owner: '' },
        { ...cases[3], owner: 'Tour Süd 2' },
    ];
    const byOwner = ownerFilter => ids(caseList(rows, 'newest', { owner, ownerFilter }));
    assert.deepEqual(byOwner(ownerKey(rows[0], owner)), [4, 1]);
    assert.deepEqual(byOwner(ownerKey({ owner: 'Tour' }, owner)), [7]);
    assert.deepEqual(byOwner(ownerKey({ owner: 'Andere Tour' }, owner)), []);
    assert.deepEqual(byOwner(''), [10, 7, 4, 1]);
});

test('owner export subset respects search, category and print status together', () => {
    const customer = { owner: 'A & B', owner_profile_id: 5 };
    const rows = [
        ...cases.map(item => ({ ...item, ...customer })),
        { ...cases[0], id: 12, owner: 'Gast', name: 'A & B' },
        { ...cases[0], id: 14, category: 'Licht', ...customer },
    ];
    const filters = { owner: 'Firma', ownerFilter: ownerKey(customer, 'Firma'), category: 'ton', status: 'unprinted', search: 'xlr' };
    assert.deepEqual(ids(caseList(rows, 'newest', filters)), [1]);
    assert.deepEqual(ids(caseList(rows, 'newest', { ...filters, search: '' })), [10, 1]);
});

test('confirmation targets changes only and checks editing and management separately', () => {
    const mark = bulkPlan('printed', cases);
    assert.deepEqual(ids(mark.items), [1, 7, 10]);
    assert.equal(mark.allowed, true);
    const reopen = bulkPlan('unprinted', cases);
    assert.deepEqual(ids(reopen.items), [4]);
    assert.equal(reopen.allowed, false);
    assert.deepEqual(bulkPlan('printed', [cases[1]]).items, []);
    assert.equal(bulkPlan('archive', mark.items).allowed, false);
    assert.equal(bulkPlan('restore', [cases[0]]).allowed, true);
    assert.equal(bulkPlan('delete', cases).allowed, false);
});
