import { suggestionKey } from './template-search.mjs';

const names = new Intl.Collator('de', { numeric: true, sensitivity: 'base' });

export function duplicateCaseName(name) {
    const base = name.trimEnd();
    const digits = base.match(/\d+$/)?.[0] ?? '';
    const suffix = digits ? (BigInt(digits) + 1n).toString().padStart(digits.length, '0') : ' (Kopie)';
    if (suffix.length > 120) {
        throw new RangeError('Die nächste Nummer passt nicht in den Case-Namen mit 120 Zeichen. Bitte kürze die Nummer.');
    }
    // Reserve room for the complete suffix without splitting a Unicode character at maxlength.
    let prefix = '';
    for (const character of base.slice(0, base.length - digits.length)) {
        if (prefix.length + character.length + suffix.length > 120) break;
        prefix += character;
    }
    return prefix + suffix;
}

// Profile names are resolved by the server. Legacy and imported labels can
// carry the same printed name as plain text, or inherit the default owner.
function ownerName(item, defaultOwner) {
    return item.owner?.trim() || defaultOwner;
}

export function ownerKey(item, defaultOwner) {
    return suggestionKey(ownerName(item, defaultOwner));
}

export function ownerOptions(cases, defaultOwner) {
    const options = new Map();
    for (const item of cases) {
        const value = ownerKey(item, defaultOwner);
        if (!options.has(value)) options.set(value, { value, label: ownerName(item, defaultOwner) });
    }
    return [...options.values()].sort((a, b) => names.compare(a.label, b.label));
}

// AUTOINCREMENT keeps insertion order even for legacy cases with no creation date.
// Always sort a copy so reordering the list doesn't change the suggestion sources.
export function caseList(cases, sort, { search = '', category, status, owner, ownerFilter } = {}) {
    const query = search.toLocaleLowerCase('de').trim();
    const list = cases.filter(item => (!ownerFilter || ownerKey(item, owner) === ownerFilter)
        && (!category || suggestionKey(item.category) === category)
        && (!status || item.printed === (status === 'printed'))
        && (!query || [item.name, item.contents, ownerName(item, owner), item.category].join(' ').toLocaleLowerCase('de').includes(query)));
    if (sort === 'name' || sort === 'name-desc') {
        const direction = sort === 'name' ? 1 : -1;
        return list.sort((a, b) => direction * names.compare(a.name, b.name) || a.id - b.id);
    }
    return list.sort((a, b) => sort === 'newest' ? b.id - a.id : a.id - b.id);
}

export function bulkPlan(action, selection) {
    const printing = action === 'printed' || action === 'unprinted';
    const items = printing ? selection.filter(item => item.printed !== (action === 'printed')) : selection;
    const allowed = items.every(item => printing ? item.can_edit : item.can_manage);
    return { items, allowed };
}
