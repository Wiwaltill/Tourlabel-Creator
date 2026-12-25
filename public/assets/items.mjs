import { enableReorder } from './reorder.mjs';
import { itemText, postForm } from './forms.mjs?v=aec46c5feb80';
import { findTemplates, suggestionItems } from './template-search.mjs';
import { enableSuggestions } from './template-suggestions.mjs';

const byId = id => document.getElementById(id);
const list = byId('case-items');
const rowTemplate = byId('item-row');
const quantityField = row => row.querySelector('[data-quantity]');
const descriptionField = row => row.querySelector('[data-description]');

function value(row) {
    const quantity = quantityField(row);
    return {
        quantity: quantity.value === '' ? null : quantity.valueAsNumber,
        description: descriptionField(row).value,
    };
}

function newRow(item) {
    const row = rowTemplate.content.firstElementChild.cloneNode(true);
    quantityField(row).value = item.quantity ?? '';
    descriptionField(row).value = item.description;
    return row;
}

function refreshLabels() {
    byId('item-head').hidden = !list.childElementCount;
    byId('no-items').hidden = !!list.childElementCount;
    byId('add-item').disabled = list.childElementCount >= 100;
    for (const [i, row] of [...list.children].entries()) {
        const name = 'Position ' + (i + 1);
        const grip = row.querySelector('[data-move]');
        grip.disabled = list.childElementCount === 1;
        grip.setAttribute('aria-label', name + ' verschieben');
        quantityField(row).setAttribute('aria-label', name + ' · Menge');
        const suggestions = row.querySelector('[role="listbox"]');
        suggestions.id = 'suggestions-' + (i + 1);
        const description = descriptionField(row);
        description.setAttribute('aria-label', name + ' · Bezeichnung');
        description.setAttribute('aria-controls', suggestions.id);
        row.querySelector('[data-bookmark]')?.setAttribute('aria-label', name + ' als Vorlage speichern');
        row.querySelector('[data-remove]').setAttribute('aria-label', name + ' entfernen');
    }
}

export function readItems() {
    return [...list.children].map(value);
}

export function setItems(items, canEdit) {
    byId('positions').classList.toggle('read-only', !canEdit);
    list.replaceChildren(...items.map(newRow));
    refreshLabels();
}

export function setupItems(catalog, onChange, cases = []) {
    function changed() {
        refreshLabels();
        onChange();
    }

    enableReorder(list, row => {
        changed();
        byId('item-status').textContent = descriptionField(row).value + ' auf Position '
            + ([...list.children].indexOf(row) + 1) + ' verschoben.';
    });

    function add(item = { quantity: 1, description: '' }, after = null) {
        if (list.childElementCount >= 100) return;
        const row = newRow(item);
        if (!item.description) quantityField(row).dataset.useDefault = '';
        if (after) after.after(row);
        else list.append(row);
        changed();
        descriptionField(row).focus();
        return row;
    }

    byId('add-item').addEventListener('click', () => add());
    enableSuggestions(list, () => suggestionItems(catalog.items, cases), onChange);
    list.addEventListener('input', event => {
        if (event.target.hasAttribute('data-quantity')) delete event.target.dataset.useDefault;
        if (event.target.hasAttribute('data-description')) {
            event.target.setCustomValidity(event.target.value.trim() ? '' : 'Bitte gib eine Bezeichnung ein.');
        }
    });
    list.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.key !== 'Enter' || event.isComposing || !event.target.matches('input')) return;
        event.preventDefault();
        const row = event.target.closest('.position-grid');
        if (event.target === quantityField(row)) descriptionField(row).focus();
        else if (event.target.value.trim()) add(undefined, row);
    });

    const dialog = byId('template-dialog');
    const picker = byId('template-picker');
    const search = byId('template-search');
    const form = byId('template-form');
    let afterClose = null;

    function editTemplate(index, item) {
        byId('template-title').textContent = index === 'new' ? 'Neue Vorlage' : 'Vorlage bearbeiten';
        picker.hidden = true;
        form.hidden = false;
        form.elements.index.value = index;
        form.elements.quantity.value = item.quantity ?? 1;
        form.elements.description.value = item.description;
        byId('template-error').hidden = true;
        byId('template-delete').hidden = index === 'new';
        form.elements.description.focus();
    }

    function templateButton(classes, title, symbol) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn ' + classes;
        button.setAttribute('aria-label', title);
        button.title = title;
        const icon = document.createElement('i');
        icon.className = 'bi bi-' + symbol;
        icon.setAttribute('aria-hidden', 'true');
        button.append(icon);
        return button;
    }

    function renderTemplates() {
        const target = byId('template-list');
        target.replaceChildren();
        for (const item of findTemplates(catalog.items, search.value)) {
            const row = document.createElement('div');
            row.className = 'list-group-item d-flex gap-2 p-0 align-items-center';
            const insert = templateButton('template-insert text-start flex-grow-1 text-break px-1 py-2',
                itemText(item) + ' hinzufügen', 'plus-circle');
            insert.append(document.createTextNode(' ' + itemText(item)));
            insert.disabled = list.childElementCount >= 100;
            insert.addEventListener('click', () => {
                afterClose = () => add(item);
                bootstrap.Modal.getInstance(dialog).hide();
            });
            row.append(insert);
            if (form) {
                const edit = templateButton('item-icon', item.description + ' bearbeiten', 'pencil');
                edit.addEventListener('click', () => editTemplate(catalog.items.indexOf(item), item));
                row.append(edit);
            }
            target.append(row);
        }
        if (!target.childElementCount) target.textContent = 'Keine Vorlagen gefunden.';
    }

    function showPicker() {
        if (form) form.hidden = true;
        picker.hidden = false;
        byId('template-title').textContent = 'Positionsvorlagen';
        search.value = '';
        renderTemplates();
        search.focus();
    }

    byId('templates').addEventListener('click', () => {
        showPicker();
        bootstrap.Modal.getOrCreateInstance(dialog).show();
    });
    dialog.addEventListener('shown.bs.modal', () => (picker.hidden ? form.elements.description : search).focus());
    dialog.addEventListener('hidden.bs.modal', () => {
        if (afterClose) afterClose();
        else byId('templates').focus({ preventScroll: true });
        afterClose = null;
    });
    search.addEventListener('input', renderTemplates);

    list.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || button.matches(':disabled')) return;
        const row = button.parentElement;
        if (button.hasAttribute('data-remove')) {
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            changed();
            (next ? descriptionField(next) : byId('add-item')).focus();
        } else if (button.hasAttribute('data-bookmark') && form) {
            editTemplate('new', value(row));
            bootstrap.Modal.getOrCreateInstance(dialog).show();
        }
    });

    if (!form) return;
    byId('template-new').addEventListener('click', () => editTemplate('new', { quantity: 1, description: '' }));
    byId('template-back').addEventListener('click', showPicker);
    async function saveTemplate(remove) {
        const data = new FormData(form);
        data.set('version', catalog.version);
        if (remove) data.set('action', 'delete_template');
        const buttons = dialog.querySelectorAll('button');
        buttons.forEach(button => button.disabled = true);
        try {
            const result = await postForm(data);
            catalog = result.catalog;
            showPicker();
        } catch (error) {
            byId('template-error').textContent = error.message;
            byId('template-error').hidden = false;
        } finally {
            buttons.forEach(button => button.disabled = false);
        }
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        saveTemplate(false);
    });
    byId('template-delete').addEventListener('click', () => {
        if (confirm('Vorlage für das gesamte Team löschen? In den Cases bleiben die Positionen erhalten.')) saveTemplate(true);
    });
}
