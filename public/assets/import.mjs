import { readLabels } from './read-labels.mjs';
import { itemText, postForm } from './forms.mjs?v=aec46c5feb80';

const byId = id => document.getElementById(id);
const fileInput = byId('pdf-files');
const drop = byId('pdf-drop');
const review = byId('import-review');
const selectAll = byId('select-import');
const submit = byId('confirm-import');
const key = text => text.trim().normalize('NFC').replace(/\s+/gu, ' ').toLocaleLowerCase('de');
const existing = JSON.parse(byId('existing').textContent).map(key);
let results = [];

function node(tag, classes, text = '') {
    const el = document.createElement(tag);
    el.className = classes;
    el.textContent = text;
    return el;
}

function status(id, text = '') {
    const el = byId(id);
    el.textContent = text;
    el.hidden = !text;
}

function selection() {
    const count = results.filter(row => row.box.checked).length;
    selectAll.indeterminate = count > 0 && count < results.length;
    selectAll.checked = count === results.length;
    submit.disabled = count === 0;
    byId('import-count').textContent = count + ' von ' + results.length + ' ausgewählt';
    submit.querySelector('span').textContent = !count ? 'Auswahl importieren'
        : count === 1 ? '1 Case importieren' : count + ' Cases importieren';
}

function render(cases) {
    const seen = new Set(existing);
    const fragment = document.createDocumentFragment();
    results = cases.map(entry => {
        const { name, owner, items, page, file } = entry;
        const duplicate = seen.has(key(name));
        seen.add(key(name));
        const row = node('div', 'd-flex gap-3 border-top py-3 align-items-start');
        const box = node('input', 'form-check-input flex-shrink-0');
        box.type = 'checkbox';
        box.setAttribute('aria-label', name + ' auswählen');
        box.checked = !duplicate;
        box.addEventListener('change', selection);
        const details = node('details', 'flex-grow-1 text-break');
        const summary = node('summary', 'fw-semibold');
        summary.append(document.createTextNode(name));
        if (duplicate) summary.append(node('span', 'badge text-bg-secondary ms-2', 'Name bereits vorhanden'));
        const count = items.length + (items.length === 1 ? ' Position' : ' Positionen');
        summary.append(node('span', 'd-block fw-normal text-body-secondary small mt-1',
            [count, owner, file, 'Seite ' + page].filter(Boolean).join(' · ')));
        const list = node('ul', 'mt-2 mb-0');
        for (const item of items) list.append(node('li', '', itemText(item)));
        details.append(summary, list);
        row.append(box, details);
        fragment.append(row);
        return { box, duplicate, entry };
    });
    byId('import-rows').replaceChildren(fragment);
    review.hidden = !results.length;
    selection();
}

async function parseFiles(files) {
    if (!files.length || fileInput.disabled) return;
    fileInput.disabled = true;
    const hadResults=!review.hidden;
    review.hidden = false;
    const done=window.PortalUI?.busy(review,{initial:!hadResults,shape:'cards'});
    status('import-error');
    status('import-warnings');
    const warnings = [], labels = [];
    try {
        for (const file of files) {
            status('import-status', file.name + ' wird gelesen …');
            try {
                const result = await readLabels(file, (page, total) =>
                    status('import-status', file.name + ' · Seite ' + page + ' von ' + total));
                warnings.push(...result.warnings.map(text => file.name + ' · ' + text));
                for (const item of result.cases) labels.push({ ...item, file: file.name });
            } catch (error) {
                warnings.push(file.name + ' · ' + error.message);
            }
            if (labels.length > 500) {
                status('import-warnings', 'Mehr als 500 Cases erkannt. Bitte wähle weniger PDFs auf einmal.');
                return;
            }
        }
        status('import-warnings', warnings.join('\n'));
        if(labels.length || !hadResults) render(labels);
    } finally {
        done?.();
        if(!hadResults && !labels.length) review.hidden=true;
        fileInput.disabled = false;
        fileInput.value = '';
        status('import-status');
    }
}

fileInput.addEventListener('change', () => parseFiles([...fileInput.files]));
for (const type of ['dragenter', 'dragover', 'dragleave', 'drop']) {
    drop.addEventListener(type, event => {
        event.preventDefault();
        drop.classList.toggle('over', type === 'dragenter' || type === 'dragover');
        if (type === 'drop') parseFiles([...event.dataTransfer.files]);
    });
}
selectAll.addEventListener('change', () => {
    for (const row of results) row.box.checked = selectAll.checked;
    selection();
});
byId('new-only').addEventListener('click', () => {
    for (const row of results) row.box.checked = !row.duplicate;
    selection();
});

review.addEventListener('submit', async event => {
    event.preventDefault();
    if (submit.disabled || fileInput.disabled) return;
    const cases = results.filter(row => row.box.checked).map(({entry}) => ({
        name: entry.name, items: entry.items,
        owner: byId('import-owner').checked && entry.owner !== review.dataset.owner ? entry.owner : '',
    }));
    const data = new FormData(review);
    data.set('cases', JSON.stringify(cases));
    status('import-error');
    review.inert = submit.disabled = fileInput.disabled = true;
    try {
        await postForm(data);
        location.assign('index.php');
    } catch (error) {
        status('import-error', error.message);
        review.inert = submit.disabled = fileInput.disabled = false;
    }
});
