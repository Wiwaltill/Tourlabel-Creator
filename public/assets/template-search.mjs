// Match both "Gerate" and "Geraete" without folding literal "ue" in names like TRUE1.
function searchKeys(text) {
    const compact = text.normalize('NFC').toLocaleLowerCase('de')
        .replace(/[\s\p{Pd}]/gu, '').replaceAll('ß', 'ss');
    return [
        compact.normalize('NFD').replace(/\p{M}/gu, ''),
        compact.replaceAll('ä', 'ae').replaceAll('ö', 'oe').replaceAll('ü', 'ue'),
    ];
}

export function suggestionKey(text) {
    return text.normalize('NFC').trim().replace(/\s+/gu, ' ').toLocaleLowerCase('de');
}

export function categorySuggestions(cases, archived = false) {
    const categories = new Map();
    for (const entry of cases) {
        if (Boolean(entry.archived) !== archived) continue;
        const key = suggestionKey(entry.category);
        if (key && !categories.has(key)) categories.set(key, { description: entry.category.trim() });
    }
    return [...categories.values()].sort((a, b) => a.description.localeCompare(b.description, 'de'));
}

// Only use cases the server supplied to this viewer. A case contributes
// its spelling, never a default quantity or a new shared template.
export function suggestionItems(templates, cases) {
    const unique = new Map();
    function add(item) {
        const key = suggestionKey(item.description);
        if (key && !unique.has(key)) unique.set(key, item);
    }
    for (const template of templates) add(template);
    for (const entry of cases) {
        if (entry.archived) continue;
        for (const { description } of entry.items) add({ description: description.trim() });
    }
    return [...unique.values()];
}

export function findTemplates(items, text) {
    if (!text.trim()) return items.slice();
    const [query, alias] = searchKeys(text);
    if (!query) return [];
    const exact = [], prefix = [], partial = [];
    for (const item of items) {
        const [name, alternate] = searchKeys(item.description);
        if (name === query || alternate === alias) exact.push(item);
        else if (name.startsWith(query) || alternate.startsWith(alias)) prefix.push(item);
        else if (name.includes(query) || alternate.includes(alias)) partial.push(item);
    }
    return [...exact, ...prefix, ...partial];
}
