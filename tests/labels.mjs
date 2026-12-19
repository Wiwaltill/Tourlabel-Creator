// Run with Node.js 18+ using the shipped jsPDF and typeface, without a server.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import jspdf from '../public/assets/vendor/jspdf/jspdf.umd.min.js';

globalThis.jspdf = jspdf;
globalThis.fetch = async url => new Response(await readFile(url));
const { createPdf, preview } = await import('../public/assets/labels.mjs');
const label = { owner: 'Bühne & Ton', name: 'Kabel 1', contents: '- 2 × 10 m XLR\r\n- 1 × Adapter 75 Ω' };

// Inspect the actual drawing commands, mapping embedded glyphs back to text.
const commands = (doc, page = 1) => doc.internal.pages[page].join('\n');
function printedText(doc, page = 1) {
    const unicode = doc.getFont().metadata.toUnicode;
    return [...commands(doc, page).matchAll(/<([0-9a-f]+)> Tj/gi)].map(([, run]) =>
        run.match(/..../g).map(id => String.fromCodePoint(unicode[parseInt(id, 16)])).join('')
    );
}

test('A4, cut contour in CMYK, exact positions and Unicode text', async () => {
    const doc = await createPdf([label, label]);
    assert.equal(doc.getNumberOfPages(), 1);
    assert.equal(doc.internal.pageSize.getWidth(), 595.28);
    assert.equal(doc.internal.pageSize.getHeight(), 841.89);
    const sheet = commands(doc);
    assert.equal(sheet.match(/0\.01 0\.98 0 0 K/g).length, 2);
    assert.match(sheet, /0\.25 w\n62\.1733 798\.9599 m/);
    assert.match(sheet, /549\.9213 455\.7599 l/);
    assert.match(sheet, /0\.25 w\n62\.1733 405\.2292 m/);
    const lines = ['Owner:', 'Case:', 'Contents:', label.owner, label.name, ...label.contents.split('\r\n')];
    assert.deepEqual(printedText(doc), [...lines, ...lines]);
    assert.match(doc.output(), /\/FontFile2/);
});

test('single, mixed, odd-sized and bottom-first batches preserve order', async () => {
    const second = { ...label, name: 'Licht' };
    const blank = { owner: label.owner, name: '', contents: '' };
    const single = await createPdf([label], { cutline: false });
    assert.doesNotMatch(commands(single), /0\.25 w/);
    assert.equal(single.getNumberOfPages(), 1);
    const odd = await createPdf([label, second, blank]);
    assert.equal(odd.getNumberOfPages(), 2);
    assert.ok(printedText(odd).includes(second.name));
    assert.deepEqual(printedText(odd, 2), ['Owner:', 'Case:', 'Contents:', label.owner]);
    const lower = await createPdf([label, second], { startBottom: true });
    assert.equal(lower.getNumberOfPages(), 2);
    assert.doesNotMatch(commands(lower), /798\.9599 m/);
    assert.match(commands(lower), /405\.2292 m/);
    assert.ok(printedText(lower, 2).includes(second.name));
});

function node(tag) {
    return {
        tag, children: [],
        setAttribute(name, value) { this[name] = value; },
        append(el) { this.children.push(el); },
        replaceChildren() { this.children = []; },
    };
}
globalThis.document = {
    baseURI: 'https://app.example.org/sub/',
    createElementNS: (_, tag) => node(tag),
};
globalThis.location = new URL(document.baseURI);

test('live preview and exported PDF wrap identically, even for long article numbers', async () => {
    const long = {
        ...label, name: 'Licht & Ton <Bühnenzubehör> für die Außenbühne',
        contents: 'ABC'.repeat(60) + '\n' + label.contents,
    };
    const container = node('div');
    preview(container, long, { logo: 'logo.php' });
    const svg = container.children[0];
    assert.equal(svg.children.find(el => el.tag === 'image').href, 'https://app.example.org/sub/logo.php');
    const lines = svg.children.filter(el => el.tag === 'text');
    assert.ok(lines.every(el => el.x + el.textLength < 527 && el.y <= 376));
    assert.deepEqual(lines.map(el => el.textContent), printedText(await createPdf([long])));
    assert.ok(lines.map(el => el.textContent).join('').includes('ABC'.repeat(60)));
    preview(container, { ...label, contents: Array(14).fill('X').join('\n') });
    assert.equal(container.children.length, 1);
    assert.equal(container.children[0].children.filter(el => el.textContent === 'X').length, 14);
});

test('oversized labels and unsupported characters fail with the case name before printing', async () => {
    await assert.rejects(createPdf([]), /mindestens/);
    const container = node('div');
    preview(container, label);
    const overflow = { ...label, contents: Array(15).fill('X').join('\n') };
    assert.throws(() => preview(container, overflow), /Kabel 1.*Inhalt/);
    assert.equal(container.children.length, 0);
    await assert.rejects(createPdf([label, overflow]), /Kabel 1.*Inhalt/);
    await assert.rejects(createPdf([{ ...label, name: 'W'.repeat(100) }]), /Case/);
    await assert.rejects(createPdf([{ ...label, contents: '🎤' }]), /Kabel 1.*🎤/);
});

test('logos stay proportional, local and embedded only once', async () => {
    globalThis.Image = class {
        naturalWidth = 1000;
        naturalHeight = 200;
        async decode() { if (this.src.endsWith('/missing.png')) throw new Error(); }
    };
    document.createElement = () => ({
        getContext: () => ({ fillRect() {}, drawImage() {} }),
        toDataURL: () => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
    });
    const doc = await createPdf([label, label], { logo: 'logo.php' });
    assert.equal(commands(doc).match(/162\.52 0 0 32\.504 /g).length, 2);
    assert.equal(commands(doc).match(/\/I0 Do/g).length, 2);
    await assert.rejects(createPdf([label], { logo: 'https://example.net/image.jpg' }), /Installation/);
    await assert.rejects(createPdf([label], { logo: 'missing.png' }), /Firmenlogo/);
});
