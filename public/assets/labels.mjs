// All measurements are in PDF points, from the top left of an A4 sheet.
// The cut contour measures 178 × 127 mm. The lower position is 138.9 mm below.
const contour = { x: 45.3543, y: 42.9301, width: 504.567, height: 360, rx: 16.819, ry: 16.8 };
const frame = { x: 59.7704, y: 57.1436, width: 475.734, height: 331.571, rx: 16.796, ry: 16.741 };
const rules = [
    { x1: 274.199, y1: 57.544, x2: 274.199, y2: 178.782, width: 2 },
    { x1: 59.770, y1: 179.108, x2: 535.504, y2: 179.108, width: 3 },
    { x1: 274.199, y1: 121.258, x2: 535.504, y2: 121.258, width: 2 },
];
const logoBox = { x: 85.984, y: 66.614, width: 162.52, height: 101.753 };
const logoTop = lower => lower ? 66.8993 : logoBox.y;
const lowerOffset = 393.7307;
const fontFile = 'LiberationSans-Bold.ttf';

// Use the same embedded typeface and measurements in the SVG and PDF.
async function loadFont() {
    const response = await fetch(new URL(`./vendor/jspdf/${fontFile}`, import.meta.url));
    if (!response.ok) return null;
    const bytes = new Uint8Array(await response.arrayBuffer());
    if (bytes[0] !== 0 || bytes[1] !== 1) return null;
    if (globalThis.FontFace && document.fonts) {
        document.fonts.add(new FontFace('LabelSans', bytes, { weight: '700' }));
    }
    let binary = '';
    for (let i = 0; i < bytes.length; i += 8192) {
        binary += String.fromCharCode(...bytes.subarray(i, i + 8192));
    }
    return btoa(binary);
}

const fontData = await loadFont().catch(() => null);

function documentWithFont() {
    if (!globalThis.jspdf?.jsPDF || !fontData) {
        throw new Error('Das PDF-Modul oder die Druckschrift fehlt. Bitte lade die Seite neu.');
    }
    const doc = new globalThis.jspdf.jsPDF({
        unit: 'pt', format: 'a4', precision: 4, compress: true, putOnlyUsedFonts: true,
    });
    doc.addFileToVFS(fontFile, fontData);
    doc.addFont(fontFile, 'LabelSans', 'bold');
    doc.setFont('LabelSans', 'bold');
    return doc;
}

// Keep explicit line breaks. Break a long article number only if it cannot
// occupy an entire line by itself.
function wrap(text, font, size, width, maxLines) {
    const lines = [];
    for (let part of text.split('\n')) {
        while (part.length) {
            if (lines.length >= maxLines) return null;
            let end = 0;
            let used = 0;
            while (end < part.length) {
                used += font.widthOfGlyph(font.characterToGlyph(part.charCodeAt(end))) * size / 1000;
                if (used > width) break;
                end++;
            }
            if (end === part.length) break;
            const space = part.lastIndexOf(' ', end);
            if (space > 0) end = space;
            lines.push(part.slice(0, end).trimEnd());
            part = part.slice(end).trimStart();
        }
        if (lines.length >= maxLines) return null;
        lines.push(part);
    }
    return lines;
}

function layout(label, font, lower = false) {
    const text = [];
    const add = (value, x, y, size = 10.07) => {
        if (value) text.push({ value, x, y, size, width: font.widthOfString(value, size, 0) });
    };
    add('Owner:', 280.6344, 75.8556);
    add('Case:', 280.6344, 136.3078);
    add('Contents:', 68.4727, 193.2837);

    function field(title, value, baseline, body = false) {
        const content = value.normalize('NFC').replace(/\r\n?/g, '\n').replace(/\t/g, '    ').trim();
        const error = message => new Error(`„${label.name || 'Leerlabel'}“ – ${title}: ${message}`);
        for (const char of content) {
            if (char !== '\n' && !font.characterToGlyph(char.codePointAt(0))) {
                throw error(`Das Zeichen „${char}“ fehlt in der Druckschrift. Bitte ersetze es.`);
            }
        }
        for (let size = 18; size >= 10; size--) {
            const first = baseline - (body ? (18 - size) * 0.8 : 0);
            const step = size * 1.2;
            const limit = body ? 1 + Math.floor((376 - first) / step) : size > 13 ? 1 : 2;
            const lines = wrap(content, font, size, body ? 458 : 246, limit);
            if (!lines) continue;
            const y = body ? first : first - (lines.length - 1) * step / 2;
            lines.forEach((line, i) => add(line, body ? 68.0315 : 280.6344, y + i * step, size));
            return;
        }
        throw error('Der Text passt nicht auf das Label. Bitte kürze ihn.');
    }

    // The lower text frames in the template have slightly different baselines.
    field('Eigentümer', label.owner, lower ? 99.7754 : 100.9787);
    field('Case', label.name, lower ? 158.8661 : 160.0694);
    field('Inhalt', label.contents, lower ? 220.7913 : 220.8842, true);
    return text;
}

function logoUrl(source) {
    const url = new URL(source, document.baseURI);
    if (url.origin !== location.origin) throw new Error('Das Logo muss aus dieser Installation stammen.');
    return url.href;
}

function svg(tag, attributes) {
    const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [key, value] of Object.entries(attributes)) el.setAttribute(key, value);
    return el;
}

let previewFont;

export function preview(container, label, { logo: defaultLogo = '', cutline = true, startBottom = false } = {}) {
    container.replaceChildren();
    previewFont ??= documentWithFont().getFont().metadata;
    const ink = '#231f20';
    const view = svg('svg', {
        viewBox: `${contour.x - 1} ${contour.y - 1} ${contour.width + 2} ${contour.height + 2}`,
        width: '100%', role: 'img', 'aria-label': `Tourlabel ${label.name}`,
        'font-family': 'LabelSans, Arial, sans-serif', 'font-weight': 700, fill: ink,
    });
    const outline = (bounds, stroke, weight) => {
        view.append(svg('rect', { ...bounds, stroke, 'stroke-width': weight, fill: 'white' }));
    };
    outline(contour, cutline ? '#ec008c' : 'none', 0.25);
    outline(frame, ink, 3);
    for (const { x1, y1, x2, y2, width } of rules) {
        view.append(svg('line', { x1, y1, x2, y2, stroke: ink, 'stroke-width': width }));
    }
    const logo = label.logo ?? defaultLogo;
    if (logo) {
        const image = svg('image', {
            ...logoBox, y: logoTop(startBottom), href: logoUrl(logo), preserveAspectRatio: 'xMidYMid meet',
        });
        image.addEventListener('error', () => {
            const warning = svg('text', {
                x: logoBox.x + logoBox.width / 2, y: logoTop(startBottom) + logoBox.height / 2,
                'text-anchor': 'middle', 'font-size': 12, fill: '#ae1d2b',
            });
            warning.textContent = 'Logo nicht verfügbar';
            image.replaceWith(warning);
        }, { once: true });
        view.append(image);
    }
    for (const { value, x, y, size, width } of layout(label, previewFont, startBottom)) {
        const line = svg('text', {
            x, y, 'font-size': size, 'xml:space': 'preserve',
            textLength: width, lengthAdjust: 'spacingAndGlyphs',
        });
        line.textContent = value;
        view.append(line);
    }
    container.append(view);
}

async function loadLogo(url, owner) {
    const image = new Image();
    image.src = url;
    try {
        await image.decode();
        const width = image.naturalWidth;
        const height = image.naturalHeight;
        const ratio = Math.min(logoBox.width / width, logoBox.height / height);
        const canvas = document.createElement('canvas');
        const scale = Math.min(1, ratio * 600 / 72);
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = 'white';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
        return { data: canvas.toDataURL('image/png'), width: width * ratio, height: height * ratio };
    } catch {
        const target = owner ? ' für „' + owner + '“' : '';
        throw new Error('Das Firmenlogo' + target + ' konnte nicht geladen werden. Bitte lade die Seite neu und prüfe die Logo-Einstellungen.');
    }
}

// jsPDF's roundedRect has asymmetric control points. Keep the four corners
// of the physical cut contour identical, even on a plotter.
function outlinePdf(doc, { x, y, width, height, rx, ry }, dy, weight) {
    const top = y + dy, bottom = top + height, right = x + width;
    const cx = rx * 0.55228475, cy = ry * 0.55228475;
    doc.setLineWidth(weight).moveTo(x + rx, top)
        .lineTo(right - rx, top)
        .curveTo(right - rx + cx, top, right, top + ry - cy, right, top + ry)
        .lineTo(right, bottom - ry)
        .curveTo(right, bottom - ry + cy, right - rx + cx, bottom, right - rx, bottom)
        .lineTo(x + rx, bottom)
        .curveTo(x + rx - cx, bottom, x, bottom - ry + cy, x, bottom - ry)
        .lineTo(x, top + ry)
        .curveTo(x, top + ry - cy, x + rx - cx, top, x + rx, top)
        .close().stroke();
}

export async function createPdf(labels, { logo: defaultLogo = '', cutline = true, startBottom = false } = {}) {
    if (!labels.length) throw new Error('Bitte wähle mindestens ein Label aus.');
    const doc = documentWithFont();
    doc.setProperties({ title: 'Tourlabels', creator: 'Tourlabel Creator' });
    const start = startBottom ? 1 : 0;
    const text = labels.map((label, index) => layout(label, doc.getFont().metadata, (index + start) % 2));
    const images = new Map();
    for (const [index, lines] of text.entries()) {
        const slot = index + start;
        if (index && slot % 2 === 0) doc.addPage();
        const dy = slot % 2 * lowerOffset;
        if (cutline) {
            doc.setDrawColor('0.01', '0.98', '0', '0');
            outlinePdf(doc, contour, dy, 0.25);
        }
        doc.setDrawColor('0', '0', '0', '1');
        outlinePdf(doc, frame, dy, 3);
        for (const rule of rules) {
            doc.setLineWidth(rule.width).line(rule.x1, rule.y1 + dy, rule.x2, rule.y2 + dy);
        }
        const label = labels[index];
        const logo = label.logo ?? defaultLogo;
        if (logo) {
            const url = logoUrl(logo);
            if (!images.has(url)) {
                // jsPDF reuses the first image for an alias, even across pages.
                const image = await loadLogo(url, label.owner);
                images.set(url, { ...image, alias: 'logo' + images.size });
            }
            const image = images.get(url);
            const x = logoBox.x + (logoBox.width - image.width) / 2;
            const y = logoTop(dy) + (logoBox.height - image.height) / 2;
            doc.addImage(image.data, 'PNG', x, y + dy, image.width, image.height, image.alias, 'FAST');
        }
        doc.setTextColor('0', '0', '0', '1');
        for (const { value, x, y, size } of lines) doc.setFontSize(size).text(value, x, y + dy);
    }
    return doc;
}
