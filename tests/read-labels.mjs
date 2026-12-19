import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import jspdf from '../public/assets/vendor/jspdf/jspdf.umd.min.js';
import { readLabels } from '../public/assets/read-labels.mjs';

// The text-only reader never paints. Satisfy the PDF.js module's canvas
// feature checks in Node without installing a native canvas implementation.
globalThis.DOMMatrix ??= class {};
globalThis.ImageData ??= class {};
globalThis.Path2D ??= class {};
globalThis.jspdf = jspdf;
globalThis.fetch = async url => {
    assert.equal(url.protocol, 'file:');
    return new Response(await readFile(url));
};
const { createPdf } = await import('../public/assets/labels.mjs');
const file = pdf => new Blob([pdf.output('arraybuffer')], { type: 'application/pdf' });

test('round trip two A4 sheets, quantities, original order and empty reserve', async () => {
    const owner = 'Bühne & Ton';
    const cases = [
        { name: 'Kabel 1', contents: '- 2 × 10 m XLR\n- 1x Adapter 75 Ω\n- Messgerät' },
        { name: 'Kabel 2', contents: '- 3x 4x4 Matrix\n- -10 dB Dämpfung' },
        { name: 'Leer', contents: '' },
        { name: '', contents: '' },
    ];
    const pdf = await createPdf(cases.map(item => ({ owner, ...item })));
    const progress = [];
    const result = await readLabels(file(pdf), (...args) => progress.push(args));
    assert.deepEqual(progress, [[1, 2], [2, 2]]);
    assert.deepEqual(result, { warnings: [], cases: [
        { page: 1, owner, name: 'Kabel 1', items: [
            { quantity: 2, description: '10 m XLR' },
            { quantity: 1, description: 'Adapter 75 Ω' },
            { quantity: null, description: 'Messgerät' },
        ] },
        { page: 1, owner, name: 'Kabel 2', items: [
            { quantity: 3, description: '4x4 Matrix' },
            { quantity: null, description: '-10 dB Dämpfung' },
        ] },
        { page: 2, owner, name: 'Leer', items: [] },
    ] });
});

test('wraps in names, descriptions and long article numbers on a half-used sheet', async () => {
    const name = 'Licht & Ton für die Außenbühne mit Kabeln';
    const owner = 'Eine lange Firmenbezeichnung mit Zusatz';
    const items = [
        { quantity: 2, description: 'Verbindungskabel für das digitale Mischpult auf der Hauptbühne' },
        { quantity: 5, description: 'A506'.repeat(28) },
    ];
    const contents = items.map(item => '- ' + item.quantity + 'x ' + item.description).join('\n');
    const pdf = await createPdf([{ owner, name, contents }], { startBottom: true, cutline: false });
    assert.deepEqual((await readLabels(file(pdf))).cases, [{ page: 1, name, owner, items }]);
});

test('InDesign-style paint order, single landscape label, duplicate overprint and text logo', async () => {
    const pdf = new jspdf.jsPDF({ unit: 'pt', orientation: 'landscape' });
    pdf.setFontSize(12).text('Contents:', 30, 180).text('Case:', 285, 110);
    pdf.text('ner:', 285 + pdf.getTextWidth('Ow'), 40).text('Ow', 285, 40);
    pdf.setFontSize(22).text('TON', 30, 75).text('Firma', 285, 70).text('Firma', 285, 70)
        .text('- 2x Kabel', 30, 245).text('- 1x Pult', 30, 215).text('Konsole', 285, 140);
    pdf.addPage().text('Seite ohne Labels', 20, 45);
    const { cases, warnings } = await readLabels(file(pdf));
    assert.deepEqual(cases, [{ page: 1, owner: 'Firma', name: 'Konsole', items: [
        { quantity: 1, description: 'Pult' }, { quantity: 2, description: 'Kabel' },
    ] }]);
    assert.match(warnings[0], /Seite 2/);
});

test('rejects invalid files, empty labels and oversized inputs without a partial import', async () => {
    await assert.rejects(readLabels(new Blob(['Not a PDF'])), /keine PDF/);
    await assert.rejects(readLabels(new Blob(['%PDF-1.6\ninvalid content'])), /öffnen/);
    const encrypted = new jspdf.jsPDF({ encryption: { userPassword: 'local-example' } });
    await assert.rejects(readLabels(file(encrypted)), /Passwortschutz/);
    await assert.rejects(readLabels({ size: 25 * 1024 ** 2 + 1 }), /25 MB/);
    const blank = await createPdf([{ name: '', owner: 'Firma', contents: '' }]);
    await assert.rejects(readLabels(file(blank)), /Keine Cases/);
    const pages = new jspdf.jsPDF();
    for (let n = 0; n < 500; n++) pages.addPage();
    await assert.rejects(readLabels(file(pages)), /500 Seiten/);
    const labels = new jspdf.jsPDF({ unit: 'pt' });
    for (let n = 0; n < 51; n++) {
        if (n) labels.addPage();
        for (let y = 10; y < 800; y += 80) {
            labels.text('Owner: Firma', 160, y).text('Case: Kabel', 160, y + 20).text('Contents:', 40, y + 40);
        }
    }
    await assert.rejects(readLabels(file(labels)), /500 Cases/);
});
