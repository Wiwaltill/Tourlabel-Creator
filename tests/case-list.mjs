import assert from 'node:assert/strict';
import { test } from 'node:test';
import { bulkPlan, caseList } from '../public/assets/case-list.mjs';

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
