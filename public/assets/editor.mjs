import { preview, createPdf } from './labels.mjs?v=owner-profiles';
import { setupItems, setItems, readItems } from './items.mjs?v=b8ff2765ef74';
import { itemText, postForm } from './forms.mjs?v=aec46c5feb80';
import { categorySuggestions, suggestionKey } from './template-search.mjs';
import { enableSuggestions } from './template-suggestions.mjs';
import { caseList, bulkPlan, duplicateCaseName, ownerKey, ownerOptions } from './case-list.mjs?v=free-number';
import { downloadPdf, printStatusPlan } from './print-job.mjs';

const byId = id => document.getElementById(id);
const { cases, owner, logo, archive, selected, catalog, profiles } = JSON.parse(byId('library').textContent);
const profileById = new Map(profiles.map(profile => [profile.id, profile]));
const ownerChoice = byId('owner-choice');
const ownerFilter = byId('owner-filter');
const form = byId('case-form');
const fields = form.elements;
const checked = new Set();
const sort = byId('sort');
const printFilter = byId('print-filter');
const printed = byId('printed');
const sortKey = 'tourlabels.caseOrder.' + location.pathname.replace(/index\.php$/, '');
const selectedCases = () => cases.filter(item => checked.has(item.id));
const bulkButtons = document.querySelectorAll('[data-bulk]');
const blank = { id: 0, version: 0, name: '', owner: '', owner_profile_id: null, category: '', items: [], can_edit: true, printed: false };
let current;
let previous;
let dirty = false;
let busy = false;
let visible = [];
let categories = [];

function element(tag, classes, text = '') {
    const node = document.createElement(tag);
    node.className = classes;
    node.textContent = text;
    return node;
}

function feedback(id, message = '') {
    byId(id).textContent = message;
    byId(id).hidden = !message;
}

function refreshOwners() {
    const previous = ownerFilter.selectedOptions[0];
    const options = ownerOptions(cases, owner);
    ownerFilter.replaceChildren(new Option('Alle Owner', ''), ...options.map(({ label, value }) =>
        new Option(label, value)));
    if (previous?.value && cases.length) {
        // Moving the last case out of a customer must not expand the export to everyone.
        if (!options.some(option => option.value === previous.value)) ownerFilter.add(previous);
        ownerFilter.value = previous.value;
    }
}

function filterOptions() {
    refreshOwners();
    categories = categorySuggestions(cases, archive);
    const filter = byId('filter');
    const before = filter.value;
    filter.replaceChildren(new Option('Alle Kategorien', ''), ...categories.map(({ description }) =>
        new Option(description, suggestionKey(description))));
    filter.value = before;
    if (filter.selectedIndex < 0) filter.value = '';
    filter.hidden = !categories.length;
}

function updateSelection() {
    printed.disabled = busy || dirty || !current.can_edit;
    const count = visible.filter(item => checked.has(item.id)).length;
    byId('all').checked = count > 0 && count === visible.length;
    byId('all').indeterminate = count > 0 && count < visible.length;
    byId('all').disabled = visible.length === 0;
    byId('counter').textContent = checked.size ? checked.size + ' ausgewählt' : visible.length + ' von ' + cases.length;
    byId('clear').hidden = !checked.size;
    byId('export').disabled = !checked.size && !visible.length;
    byId('export').querySelector('span').textContent = checked.size ? 'Auswahl als PDF (' + checked.size + ')'
        : ownerFilter.value ? 'PDF exportieren (' + visible.length + ')' : 'PDF exportieren';

    byId('bulk-actions').hidden = !checked.size;
    if (!checked.size) return;
    const selection = selectedCases();
    const locked = selection.filter(item => !item.can_manage).length;
    const unsaved = dirty && checked.has(current.id);
    const hidden = checked.size - count;
    feedback('bulk-hidden', hiddenWarning(hidden));
    byId('bulk-permissions').hidden = !locked;
    byId('bulk-readonly').hidden = archive || !selection.some(item => !item.can_edit);
    byId('keep-own').hidden = locked === checked.size;
    byId('bulk-unsaved').hidden = !unsaved;
    for (const button of bulkButtons) {
        const { items, allowed } = bulkPlan(button.dataset.bulk, selection);
        button.hidden = !items.length;
        button.disabled = busy || !allowed || unsaved;
    }
}

function hiddenWarning(count) {
    return count ? (count === 1 ? '1 markiertes Case ist' : count + ' markierte Cases sind') + ' durch den Filter ausgeblendet.' : '';
}

function renderList() {
    visible = caseList(cases, sort.value, {
        search: byId('search').value, category: byId('filter').value, status: printFilter.value,
        owner, ownerFilter: ownerFilter.value,
    });
    byId('total').textContent = '(' + cases.length + ')';
    byId('empty').hidden = !!cases.length;
    byId('no-results').hidden = !!visible.length || !cases.length;
    byId('selection').hidden = !cases.length;
    const rows = document.createDocumentFragment();
    for (const item of visible) {
        const row = element('div', 'case-row list-group-item');
        row.classList.toggle('chosen', item.id === current.id);
        const box = element('input', 'form-check-input m-0 flex-shrink-0');
        box.type = 'checkbox';
        box.setAttribute('aria-label', item.name + ' auswählen');
        box.checked = checked.has(item.id);
        box.addEventListener('change', () => {
            if (box.checked) checked.add(item.id);
            else checked.delete(item.id);
            updateSelection();
        });
        const button = element('button', 'open-case');
        button.type = 'button';
        button.setAttribute('aria-current', String(item.id === current.id));
        button.append(element('span', 'fw-semibold text-break', item.name));
        const count = item.items.length;
        const meta = [item.owner, item.category, count + (count === 1 ? ' Position' : ' Positionen'), !item.can_edit && !archive ? 'Nur lesen' : ''];
        button.append(element('span', 'small text-body-secondary text-truncate', meta.filter(Boolean).join(' · ')));
        button.append(item.printed
            ? element('span', 'badge rounded-pill bg-success-subtle text-success-emphasis', 'Gedruckt')
            : element('span', 'badge rounded-pill bg-body-secondary text-body-secondary', 'Offen'));
        button.addEventListener('click', () => openItem(item));
        const arrow = element('i', 'bi bi-chevron-right text-body-secondary small');
        arrow.setAttribute('aria-hidden', 'true');
        row.append(box, button, arrow);
        rows.append(row);
    }
    byId('rows').replaceChildren(rows);
    updateSelection();
}

function profileOptions() {
    const group = byId('owner-profiles');
    group.hidden = !profileById.size;
    group.replaceChildren(...[...profileById.values()]
        .sort((a, b) => a.name.localeCompare(b.name, 'de', { numeric: true }))
        .map(profile => new Option(profile.name, profile.id)));
}

function draft() {
    const profile = profileById.get(Number(ownerChoice.value));
    return {
        name: fields.namedItem('name').value,
        category: fields.namedItem('category').value,
        owner: profile?.name ?? (ownerChoice.value === 'manual' ? fields.namedItem('owner').value : ''),
        owner_profile_id: profile?.id ?? null,
        owner_profile_version: profile?.version ?? null,
        items: readItems(),
    };
}

function printable(item) {
    const contents = item.items.filter(position => position.description.trim())
        .map(position => '- ' + itemText(position)).join('\n');
    const profile = profileById.get(item.owner_profile_id);
    return { name: item.name.trim(), owner: profile?.name ?? (item.owner.trim() || owner), logo: profile?.logo ?? logo, contents };
}

function updatePreview() {
    const data = draft();
    const wasDirty = dirty;
    dirty = ['name', 'owner', 'owner_profile_id', 'category'].some(key => data[key] !== current[key])
        || JSON.stringify(data.items) !== JSON.stringify(current.items);
    if (wasDirty !== dirty) updateSelection();
    const label = printable(data);
    byId('manual-owner').hidden = ownerChoice.value !== 'manual';
    const thumb = byId('owner-logo');
    thumb.hidden = !label.logo;
    if (label.logo && thumb.getAttribute('src') !== label.logo) thumb.src = label.logo;
    if (byId('add-logo')) byId('add-logo').hidden = !!label.logo;
    byId('cancel').hidden = !dirty && (!!current.id || !previous);
    byId('save').disabled = busy || (!!current.id && !dirty);
    byId('status').textContent = dirty ? 'Nicht gespeichert' : current.id
        ? (archive ? 'Archiviert' : !current.can_edit ? 'Nur lesen' : 'Gespeichert') + ' · ' + current.creator_name : '';
    try {
        preview(byId('preview'), label);
        feedback('print-warning');
        byId('single').disabled = !data.name.trim();
    } catch (error) {
        feedback('print-warning', error.message);
        byId('single').disabled = true;
    }
}

function show(item, source = item) {
    current = item;
    if (item.id) previous = item;
    byId('editor').hidden = archive && !item.id;
    byId('heading').textContent = !item.id ? 'Neues Case' : item.can_edit ? 'Case bearbeiten' : 'Case ansehen';
    for (const key of ['id','version','name','category']) fields.namedItem(key).value = source[key];
    ownerChoice.value = source.owner_profile_id ?? (source.owner ? 'manual' : '');
    fields.namedItem('owner').value = source.owner_profile_id ? '' : source.owner;
    setItems(source.items, item.can_edit);
    form.querySelector('fieldset').disabled = !item.can_edit;
    byId('save').hidden = !item.can_edit;
    byId('print-toggle').hidden = !item.id;
    printed.checked = item.printed;
    byId('menu').hidden = !item.id || (archive && !item.can_manage);
    if (!archive) {
        byId('archive').hidden = byId('share').hidden = !item.can_manage;
        byId('share').href = 'index.php?page=share&case=' + item.id;
    }
    feedback('error');
    updatePreview();
    renderList();
    const url = new URL(location.href);
    if (item.id) url.searchParams.set('case', item.id);
    else url.searchParams.delete('case');
    history.replaceState(null, '', url);
}

function canLeave() {
    return !busy && (!dirty || confirm('Ungespeicherte Änderungen verwerfen?'));
}

function openItem(item, source) {
    if (!canLeave()) return;
    show(item, source);
    if (matchMedia('(max-width: 991px)').matches) byId('editor').scrollIntoView({ block: 'start' });
    if (!item.id) fields.namedItem('name').focus();
}

function resetFilters() {
    byId('search').value = byId('filter').value = printFilter.value = ownerFilter.value = '';
    refreshOwners();
    renderList();
}

window.addEventListener('beforeunload', event => {
    if (dirty || busy) {
        event.preventDefault();
        event.returnValue = '';
    }
});
byId('new')?.addEventListener('click', () => openItem(blank));
byId('duplicate')?.addEventListener('click', async () => {
    if (busy) return;
    const copy = { ...blank, ...draft() };
    const fieldset = form.querySelector('fieldset');
    try {
        let names = [];
        if (/\d$/.test(copy.name.trimEnd())) {
            busy = true;
            fieldset.disabled = true;
            byId('cancel').disabled = true;
            updateSelection();
            const data = new FormData();
            data.set('csrf', fields.namedItem('csrf').value);
            data.set('action', 'numbered_names');
            names = (await postForm(data)).names;
        }
        copy.name = duplicateCaseName(copy.name, names);
    } catch (error) {
        feedback('error', error.message);
        return;
    } finally {
        busy = false;
        byId('cancel').disabled = false;
        fieldset.disabled = !current.can_edit;
        updateSelection();
    }
    openItem(blank, copy);
});
byId('cancel').addEventListener('click', () => show(current.id ? current : previous || blank));
byId('search').addEventListener('input', renderList);
ownerFilter.addEventListener('change', () => {
    checked.clear();
    refreshOwners();
    renderList();
    byId('rows').scrollTop = 0;
    if (ownerFilter.value && visible.length && !dirty && !busy && !visible.includes(current)) show(visible[0]);
});
byId('filter').addEventListener('change', renderList);
printFilter.addEventListener('change', renderList);
sort.addEventListener('change', () => {
    try { localStorage.setItem(sortKey, sort.value); } catch { /* Storage is optional. */ }
    renderList();
    byId('rows').scrollTop = 0;
});
byId('reset').addEventListener('click', resetFilters);
byId('all').addEventListener('change', event => {
    for (const item of visible) {
        if (event.target.checked) checked.add(item.id);
        else checked.delete(item.id);
    }
    renderList();
});
byId('clear').addEventListener('click', () => {
    checked.clear();
    renderList();
});
byId('keep-own').addEventListener('click', () => {
    for (const item of selectedCases()) {
        if (!item.can_manage) checked.delete(item.id);
    }
    renderList();
});
form.addEventListener('input', updatePreview);
enableSuggestions(byId('category-field'), () => categories, updatePreview, { category: true });
setupItems(catalog, updatePreview, cases);

// Creating a profile saves the shared name/logo pair, leaving the case as a draft.
const ownerDialog = byId('owner-dialog');
if (ownerDialog) {
    const ownerForm = byId('owner-form');
    const submit = ownerForm.querySelector('button[type=submit]');
    ownerDialog.addEventListener('shown.bs.modal', () => ownerForm.elements.namedItem('name').focus());
    ownerDialog.addEventListener('hide.bs.modal', event => {
        if (busy) event.preventDefault();
    });
    ownerDialog.addEventListener('hidden.bs.modal', () => {
        ownerForm.reset();
        feedback('owner-error');
    });
    ownerForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || submit.disabled) return;
        const data = new FormData(ownerForm);
        busy = true;
        for (const control of ownerForm.elements) control.disabled = true;
        feedback('owner-error');
        try {
            const { profile } = await postForm(data);
            profileById.set(profile.id, profile);
            profileOptions();
            ownerChoice.value = profile.id;
        } catch (error) {
            feedback('owner-error', error.message);
            return;
        } finally {
            busy = false;
            for (const control of ownerForm.elements) control.disabled = false;
        }
        updatePreview();
        bootstrap.Modal.getInstance(ownerDialog).hide();
        notifySuccess('Profil angelegt und ausgewählt. Speichere das Case, um die Auswahl zu übernehmen.');
    });
}

let timer;
function notifySuccess(message) {
    feedback('notice', message);
    clearTimeout(timer);
    timer = setTimeout(() => feedback('notice'), 3500);
}

// Keep the shared cases array and any unrelated draft, including a new case.
function removeFromList(ids) {
    const index = visible.findIndex(item => item.id === current.id);
    const next = visible.find((item, i) => i > index && !ids.has(item.id))
        || visible.find(item => !ids.has(item.id));
    for (const id of ids) checked.delete(id);
    for (let i = cases.length - 1; i >= 0; i--) {
        if (ids.has(cases[i].id)) cases.splice(i, 1);
    }
    if (previous && ids.has(previous.id)) previous = null;
    filterOptions();
    if (ids.has(current.id)) {
        if (!next) {
            if (ownerFilter.value) renderList();
            else resetFilters();
        }
        show(next || visible[0] || blank);
    } else {
        updatePreview();
        renderList();
    }
}

async function save(action) {
    if (busy) return;
    const data = new FormData(form);
    data.set('action', action);
    if (action === 'save') {
        const item = draft();
        data.set('items', JSON.stringify(item.items));
        data.set('owner', item.owner);
        data.set('owner_profile_id', item.owner_profile_id ?? '');
        data.set('owner_profile_version', item.owner_profile_version ?? '');
    }
    busy = true;
    updateSelection();
    form.querySelector('fieldset').disabled = true;
    byId('save').disabled = true;
    byId('cancel').disabled = true;
    feedback('error');
    try {
        const result = await postForm(data);
        const index = cases.findIndex(item => item.id === current.id);
        if (result.case) {
            if (index >= 0) cases[index] = result.case;
            else cases.push(result.case);
            if (ownerFilter.value && ownerKey(result.case, owner) !== ownerFilter.value) checked.delete(result.case.id);
            filterOptions();
            show(result.case);
            if (!ownerFilter.value && !visible.includes(result.case)) resetFilters();
            const rows = byId('rows');
            const chosen = rows.querySelector('.chosen');
            if (chosen) rows.scrollTop = chosen.offsetTop - rows.clientHeight / 2;
        } else {
            removeFromList(new Set([current.id]));
        }
        notifySuccess(result.message || 'Case gespeichert.');
    } catch (error) {
        feedback('error', error.message);
    } finally {
        busy = false;
        updateSelection();
        form.querySelector('fieldset').disabled = !current.can_edit;
        byId('save').disabled = !!current.id && !dirty;
        byId('cancel').disabled = false;
    }
}
form.addEventListener('submit', event => {
    event.preventDefault();
    if (current.can_edit) save('save');
});
for (const [action, message] of Object.entries({
    archive: 'Case ins Archiv verschieben?', restore: 'Case wiederherstellen?',
    delete: 'Case einschließlich aller Freigaben endgültig löschen?',
})) {
    byId(action)?.addEventListener('click', () => {
        if (canLeave() && confirm(message)) save(action);
    });
}

function submitSelection(action, rows) {
    const data = new FormData();
    data.set('csrf', fields.namedItem('csrf').value);
    data.set('action', 'bulk_' + action);
    data.set('cases', JSON.stringify(rows));
    return postForm(data);
}

function applyPrintUpdates(updates) {
    // Keep references held by the editor and any unrelated unsaved draft intact.
    const changes = new Map(updates.map(update => [update.id, update]));
    for (const item of cases) {
        if (changes.has(item.id)) Object.assign(item, changes.get(item.id));
    }
    fields.namedItem('version').value = current.version;
    printed.checked = current.printed;
    renderList();
}

printed.addEventListener('change', async () => {
    if (busy || dirty || !current.id || !current.can_edit) return;
    busy = true;
    updateSelection();
    form.querySelector('fieldset').disabled = true;
    feedback('error');
    try {
        const result = await submitSelection(printed.checked ? 'printed' : 'unprinted', [
            { id: current.id, version: current.version },
        ]);
        applyPrintUpdates(result.updates);
        notifySuccess(result.message);
    } catch (error) {
        printed.checked = current.printed;
        feedback('error', error.message);
    } finally {
        busy = false;
        form.querySelector('fieldset').disabled = !current.can_edit;
        updateSelection();
    }
});

// The confirmation lists only cases that will change, including those outside the filter.
const bulkDialog = byId('bulk-dialog');
const bulkConfirm = byId('bulk-confirm');
let pendingBulk;
const bulkActions = {
    printed: ['als gedruckt markieren', 'Bereits gedruckte Cases bleiben unverändert.'],
    unprinted: ['als offen markieren', 'Bereits offene Cases bleiben unverändert.'],
    archive: ['archivieren', 'Im Archiv kannst du die Cases wiederherstellen oder endgültig löschen.'],
    restore: ['wiederherstellen', 'Die Cases werden wieder in der aktiven Case-Liste angezeigt.'],
    delete: ['endgültig löschen', 'Alle aufgeführten Cases und ihre Freigaben werden dauerhaft gelöscht. Das lässt sich nicht rückgängig machen.'],
};

for (const button of bulkButtons) {
    button.addEventListener('click', () => {
        const action = button.dataset.bulk;
        const { items, allowed } = bulkPlan(action, caseList(selectedCases(), sort.value));
        if (busy || !items.length || !allowed || (dirty && checked.has(current.id))) return;
        const [verb, explanation] = bulkActions[action];
        const label = items.length + (items.length === 1 ? ' Case ' : ' Cases ') + verb;
        const shown = new Set(visible.map(item => item.id));
        pendingBulk = { action, rows: items.map(({id, version}) => ({id, version})) };
        byId('bulk-title').textContent = label + '?';
        byId('bulk-explanation').textContent = explanation;
        byId('bulk-explanation').classList.toggle('text-danger', action === 'delete');
        feedback('bulk-filter-warning', hiddenWarning(items.filter(item => !shown.has(item.id)).length));
        feedback('bulk-error');
        byId('bulk-cases').replaceChildren(...items.map(item => {
            const row = element('li', 'list-group-item px-0 text-break', item.name);
            if (item.category) row.append(element('span', 'text-body-secondary small', ' · ' + item.category));
            if (!shown.has(item.id)) row.append(element('span', 'badge text-bg-secondary ms-2', 'Ausgeblendet'));
            return row;
        }));
        bulkConfirm.className = action === 'delete' ? 'btn btn-danger' : 'btn btn-primary';
        bulkConfirm.textContent = label;
        bootstrap.Modal.getOrCreateInstance(bulkDialog).show(button);
    });
}

bulkDialog.addEventListener('hide.bs.modal', event => {
    if (busy) event.preventDefault();
});
bulkDialog.addEventListener('hidden.bs.modal', () => {
    const trigger = document.querySelector('[data-bulk="' + pendingBulk.action + '"]');
    pendingBulk = null;
    (checked.size ? trigger : byId('search')).focus({ preventScroll: true });
});
bulkConfirm.addEventListener('click', async () => {
    if (busy || !pendingBulk) return;
    const { action, rows } = pendingBulk;
    busy = true;
    bulkDialog.querySelectorAll('button').forEach(button => button.disabled = true);
    feedback('bulk-error');
    try {
        const result = await submitSelection(action, rows);
        if (action === 'printed' || action === 'unprinted') {
            checked.clear();
            applyPrintUpdates(result.updates);
        } else {
            removeFromList(new Set(rows.map(row => row.id)));
        }
        notifySuccess(result.message);
    } catch (error) {
        feedback('bulk-error', error.message);
        return;
    } finally {
        busy = false;
        updateSelection();
        bulkDialog.querySelectorAll('button').forEach(button => button.disabled = false);
        byId('save').disabled = !!current.id && !dirty;
    }
    bootstrap.Modal.getInstance(bulkDialog).hide();
});

// Keep quantities and order local to this print job.
const pdfForm = byId('pdf-form');
const pdfItems = byId('export-items');
const exportDialog = byId('export-dialog');
const markPrinted = byId('mark-printed');
let printRows = [];
const reserve = byId('reserve');
const reserveOwner = byId('reserve-owner');
let reserveLabels = [];
const bottom = () => byId('position').value === 'bottom';
function tally() {
    byId('reserve-options').hidden = !reserve.checked || reserveLabels.length < 2;
    const count = [...pdfItems.querySelectorAll('input')].reduce((n, input) => n + Number(input.value), Number(reserve.checked));
    const pages = Math.ceil((count + Number(bottom())) / 2);
    byId('pages').textContent = count + (count === 1 ? ' Label' : ' Labels') + ' · ' + pages + (pages === 1 ? ' A4-Seite' : ' A4-Seiten');
}
function printDialog(casesToPrint) {
    const items = casesToPrint.map(printable);
    const plan = printStatusPlan(casesToPrint);
    printRows = plan.rows;
    markPrinted.checked = printRows.length > 0;
    markPrinted.disabled = !printRows.length;
    feedback('mark-printed-hint', plan.hint);
    pdfItems.replaceChildren();
    feedback('pdf-error');
    reserve.checked = false;
    reserveLabels = [...new Map(items.map(({ owner, logo }) => [
        JSON.stringify([owner, logo]), { name: '', owner, logo, contents: '' },
    ])).values()];
    reserveOwner.replaceChildren(...reserveLabels.map((label, index) =>
        new Option(label.owner + (label.logo === logo ? ' · Standardlogo' : ''), index)));
    for (const item of items) {
        const row = element('div', 'd-flex align-items-center gap-2 py-1');
        row.labelData = item;
        if (items.length > 1) {
            for (const [up, title] of [[true, 'Nach oben'], [false, 'Nach unten']]) {
                const move = element('button','btn btn-sm btn-outline-secondary');
                move.type = 'button';
                move.title = title;
                move.setAttribute('aria-label', item.name + ' · ' + title);
                move.append(element('i', 'bi bi-arrow-' + (up ? 'up' : 'down')));
                move.addEventListener('click', () => {
                    if (up && row.previousElementSibling) row.previousElementSibling.before(row);
                    if (!up && row.nextElementSibling) row.nextElementSibling.after(row);
                    move.focus();
                });
                row.append(move);
            }
        }
        const copies = element('input', 'form-control form-control-sm copies');
        Object.assign(copies, { type: 'number', min: '1', max: '99', value: '1', required: true });
        copies.setAttribute('aria-label', 'Exemplare für ' + item.name);
        const title = element('span', 'me-auto text-break', item.name);
        title.append(element('small', 'd-block text-body-secondary', item.owner));
        row.append(title, copies);
        pdfItems.append(row);
    }
    tally();
    bootstrap.Modal.getOrCreateInstance(exportDialog).show();
}
byId('single').addEventListener('click', () => {
    if (!busy && form.reportValidity()) printDialog([{ ...current, ...draft(), unsaved: dirty }]);
});
byId('export').addEventListener('click', () => {
    if (busy) return;
    const items = checked.size ? caseList(selectedCases(), sort.value) : visible;
    if (dirty && !confirm('Der Sammelexport verwendet nur gespeicherte Cases. Trotzdem fortfahren?')) return;
    printDialog(items);
});
exportDialog.addEventListener('hide.bs.modal', event => {
    if (busy) event.preventDefault();
});
pdfForm.addEventListener('input', tally);
pdfForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy) return;
    const rows = markPrinted.checked ? printRows : [];
    busy = true;
    const controls = [...pdfForm.elements].filter(control => !control.disabled);
    for (const control of controls) control.disabled = true;
    feedback('pdf-error');
    feedback('export-warning');
    try {
        const labels = [];
        for (const row of pdfItems.children) {
            const amount = row.querySelector('input').valueAsNumber;
            if (amount + labels.length > 1000) throw new Error('Bitte verteile mehr als 1000 Labels auf mehrere PDFs.');
            for (let n = 0; n < amount; n++) labels.push(row.labelData);
        }
        if (reserve.checked) labels.push(reserveLabels[reserveOwner.selectedIndex]);
        const pdf = await createPdf(labels, { cutline: byId('cut').checked, startBottom: bottom() });
        const name = labels.length === 1 ? 'Tourlabel-' + labels[0].name.replace(/[^\p{L}\p{N}._-]+/gu, '-') : 'Tourlabels';
        const result = await downloadPdf(pdf, name + '.pdf', rows, targets => submitSelection('printed', targets));
        if (result?.updates) {
            if (printFilter.value === 'unprinted') {
                for (const { id } of result.updates) checked.delete(id);
            }
            applyPrintUpdates(result.updates);
            notifySuccess(result.message);
        } else if (result?.warning) {
            feedback('export-warning', result.warning);
            byId('export-warning').scrollIntoView({ block: 'center' });
        }
    } catch (error) {
        feedback('pdf-error', error.message || String(error));
        return;
    } finally {
        busy = false;
        for (const control of controls) control.disabled = false;
        updateSelection();
    }
    bootstrap.Modal.getInstance(exportDialog).hide();
});

try {
    const savedOrder = localStorage.getItem(sortKey);
    if ([...sort.options].some(option => option.value === savedOrder)) sort.value = savedOrder;
} catch { /* Storage is optional. */ }
profileOptions();
filterOptions();
show(cases.find(item => item.id === selected) || caseList(cases, sort.value)[0] || blank);
