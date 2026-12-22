// Some InDesign exports paint every heading before any of the values. Rebuild
// visual lines first, including fragmented words and overprinted text.
function textLines(page, items) {
    const view = page.getViewport({ scale: 1, rotation: 0 });
    const chunks = [];
    let length = 0;
    for (const item of items) {
        if (!item.str?.trim()) continue;
        length += item.str.length;
        if (length > 100000 || chunks.length >= 10000) throw new Error('Textlimit');
        const [x, y] = view.convertToViewportPoint(...item.transform.slice(4));
        chunks.push({ x, y, height: item.height, right: x + item.width, text: item.str });
    }
    chunks.sort((a, b) => a.y - b.y);
    const lines = [];
    for (let i = 0; i < chunks.length;) {
        const first = chunks[i];
        const fragments = [];
        do {
            fragments.push(chunks[i++]);
        } while (i < chunks.length && chunks[i].y - first.y < Math.max(1, first.height * 0.2));
        let line, previous;
        for (const part of fragments.sort((a, b) => a.x - b.x)) {
            if (previous?.text === part.text && Math.abs(previous.x - part.x) < 0.5) continue;
            const gap = part.x - (line?.right ?? 0);
            if (!line || gap > 2 * part.height) {
                line = { ...part };
                lines.push(line);
            } else {
                line.text += (gap > 0.15 * part.height ? ' ' : '') + part.text;
                line.right = Math.max(line.right, part.right);
            }
            previous = part;
        }
    }
    for (const line of lines) line.text = line.text.trim().replace(/\s+/gu, ' ').normalize('NFC');
    return lines;
}

const ownerHeading = /^(?:Owner|Eigentümer|Besitzer)\s*:\s*/i;
const caseHeading = /^Case\s*:\s*/i;
const contentsHeading = /^(?:Contents?|Inhalt)\s*:\s*/i;
// Keep signs and model numbers (e.g. -10 dB, 4x4) intact, as for legacy cases.
const bullet = /^(?:[-–—](?:\s+|$)|•\s*)/u;
const amount = /^([1-9]\d{0,3})\s*[x×]\s+(.+)$/iu;

// The app only breaks a word if it fills the entire field. In that case
// restore the article number without adding a space in the middle.
function joinLines(lines, fieldWidth) {
    let text = '', previous;
    for (const line of lines) {
        if (!line.text) continue;
        const hardBreak = previous && !previous.text.includes(' ')
            && previous.right - previous.x > fieldWidth - previous.height;
        if (previous && !hardBreak) text += ' ';
        text += line.text;
        previous = line;
    }
    return text;
}

function readItems(lines) {
    const groups = [];
    const hasBullets = lines.some(line => bullet.test(line.text));
    for (const line of lines) {
        if (!groups.length || !hasBullets || bullet.test(line.text)) groups.push([]);
        groups.at(-1).push(line);
    }
    return groups.map(group => {
        const text = joinLines(group, 458).replace(bullet, '').trim();
        const match = amount.exec(text);
        return match ? { quantity: Number(match[1]), description: match[2] }
                     : { quantity: null, description: text };
    });
}

function readBlock(lines, page, result) {
    const field = lines.findIndex(line => caseHeading.test(line.text));
    const contents = lines.findIndex(line => contentsHeading.test(line.text));
    if (field <= 0 || contents <= field) {
        result.warnings.push('Seite ' + page + ' enthält ein Label mit unvollständigen Überschriften.');
        return;
    }
    function header(start, end, pattern) {
        const title = lines[start];
        // Ignore lettering in the logo to the left of the header fields.
        const values = lines.slice(start + 1, end).filter(line => line.x >= title.x - title.height);
        return joinLines([{ ...title, text: title.text.replace(pattern, '') }, ...values], 246);
    }
    const owner = header(0, field, ownerHeading);
    const name = header(field, contents, caseHeading);
    const body = lines.slice(contents + 1);
    const first = lines[contents].text.replace(contentsHeading, '');
    if (first) body.unshift({ ...lines[contents], text: first });
    if (!name && !body.length) return; // Reserve label with just the company name.
    if (!name) {
        result.warnings.push('Auf Seite ' + page + ' wurde ein Label ohne Case-Namen übersprungen.');
        return;
    }
    const items = readItems(body);
    const printed = items.map(({ quantity, description }) =>
        '- ' + (quantity === null ? '' : quantity + 'x ') + description).join('\n');
    if ([...name].length > 120 || [...owner].length > 120 || items.length > 100 || [...printed].length > 3000) {
        result.warnings.push('Ein Label auf Seite ' + page + ' ist zu lang und wurde übersprungen.');
        return;
    }
    if (items.some(item => !item.description) || /[\p{Cc}]/u.test(name + owner + printed.replaceAll('\n', ''))) {
        result.warnings.push('Auf Seite ' + page + ' wurde ein Label mit unlesbaren Angaben übersprungen.');
        return;
    }
    result.cases.push({ page, name, owner, items });
}

function readPage(lines, page, result) {
    const starts = [];
    lines.forEach((line, index) => {
        if (ownerHeading.test(line.text)) starts.push(index);
    });
    if (!starts.length) {
        result.warnings.push('Auf Seite ' + page + ' wurden keine lesbaren Tourlabels erkannt.');
    }
    starts.forEach((start, index) => readBlock(lines.slice(start, starts[index + 1]), page, result));
}

export async function readLabels(file, onProgress = () => {}) {
    if (!file?.size || file.size > 25 * 1024 * 1024) {
        throw new Error('Bitte wähle eine PDF-Datei mit höchstens 25 MB aus.');
    }
    const data = new Uint8Array(await file.arrayBuffer().catch(() => {
        throw new Error('Die Datei konnte nicht gelesen werden. Bitte wähle sie erneut aus.');
    }));
    if (!new TextDecoder().decode(data.subarray(0, 1024)).includes('%PDF-')) {
        throw new Error('Die Datei ist keine PDF-Datei.');
    }
    const pdfjs = await import('./vendor/pdfjs/pdf.min.mjs?v=6.5.438').catch(() => {
        throw new Error('Das Modul für den PDF-Import konnte nicht geladen werden. Bitte lade die Seite neu.');
    });
    pdfjs.GlobalWorkerOptions.workerSrc = new URL('./vendor/pdfjs/pdf.worker.min.mjs?v=6.5.438', import.meta.url).href;
    // Only read the embedded text layer. Never render images, run actions or
    // fetch fonts and other resources referenced by the document.
    const task = pdfjs.getDocument({
        data, isEvalSupported: false, useWorkerFetch: false, useWasm: false, enableXfa: false,
        disableFontFace: true, isImageDecoderSupported: false, stopAtErrors: true, verbosity: 0,
    });
    const result = { cases: [], warnings: [] };
    try {
        const doc = await task.promise.catch(error => {
            if (error.name === 'PasswordException') throw new Error('Bitte wähle eine PDF ohne Passwortschutz.');
            throw new Error('Die PDF lässt sich nicht öffnen. Prüfe, ob die Datei vollständig und lesbar ist.');
        });
        if (doc.numPages > 500) throw new Error('Eine PDF darf höchstens 500 Seiten enthalten.');
        for (let number = 1; number <= doc.numPages; number++) {
            let page;
            try {
                page = await doc.getPage(number);
                const { items } = await page.getTextContent();
                readPage(textLines(page, items), number, result);
            } catch {
                result.warnings.push('Seite ' + number + ' konnte nicht gelesen werden.');
            } finally {
                page?.cleanup();
            }
            if (result.cases.length > 500) throw new Error('Bitte importiere höchstens 500 Cases auf einmal.');
            onProgress(number, doc.numPages);
        }
    } finally {
        await task.destroy();
    }
    if (!result.cases.length) {
        throw new Error('Keine Cases erkannt. Wähle eine PDF mit markierbarem Text und den Feldern „Owner“, „Case“ und „Contents“. Scans werden nicht unterstützt.');
    }
    return result;
}
