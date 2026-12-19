import assert from 'node:assert/strict';
import { test } from 'node:test';
import { downloadPdf, printStatusPlan } from '../public/assets/print-job.mjs';

const open = { id: 1, version: 3, can_edit: true, printed: false, archived: false };

test('print jobs capture only the exported, editable, open case versions', () => {
    const editable = { ...open, id: 5, version: 9 };
    const plan = printStatusPlan([editable, { ...open, id: 2, printed: true },
        { ...open, id: 3, can_edit: false }, open]);
    editable.version++;
    assert.deepEqual(plan.rows, [{ id: 5, version: 9 }, { id: 1, version: 3 }]);
    assert.match(plan.hint, /2 von 4/);
    assert.deepEqual(printStatusPlan([open]), { rows: [{ id: 1, version: 3 }], hint: '' });
});

test('disabled print status explains drafts, archived, read-only and already printed cases', () => {
    for (const [changes, explanation] of [
        [{ id: 0 }, /Speichere/],
        [{ unsaved: true }, /Speichere/],
        [{ archived: true, can_edit: false }, /Archiv/],
        [{ can_edit: false }, /Bearbeitungsrechte/],
        [{ printed: true }, /bereits/],
    ]) {
        const { rows, hint } = printStatusPlan([{ ...open, ...changes }]);
        assert.deepEqual(rows, []);
        assert.match(hint, explanation);
    }
});

test('status changes once for the batch, only after PDF handoff', async () => {
    const events = [];
    const pdf = { async save(name, options) {
        assert.equal(name, 'Labels.pdf');
        assert.equal(options.returnPromise, true);
        await Promise.resolve();
        events.push('download');
    } };
    const { rows } = printStatusPlan([open, { ...open, id: 2 }]);
    const result = await downloadPdf(pdf, 'Labels.pdf', rows, async targets => {
        events.push('printed');
        return { updates: targets };
    });
    assert.deepEqual(events, ['download', 'printed']);
    assert.deepEqual(result.updates, rows);
});

test('opting out still downloads the PDF without changing any status', async () => {
    const events = [];
    await downloadPdf({ save: () => events.push('download') }, 'Labels.pdf', [], () => events.push('printed'));
    assert.deepEqual(events, ['download']);
});

test('a failed download never marks a case printed', async () => {
    let marked = false;
    const pdf = { save: async () => { throw new Error('PDF failed'); } };
    await assert.rejects(downloadPdf(pdf, 'Labels.pdf', printStatusPlan([open]).rows, () => { marked = true; }), /PDF failed/);
    assert.equal(marked, false);
});

test('conflicts after a successful download show a warning without a second download', async () => {
    let downloads = 0;
    const pdf = { save: () => downloads++ };
    const result = await downloadPdf(pdf, 'Labels.pdf', printStatusPlan([open]).rows,
        async () => { throw new Error('Versionskonflikt'); });
    assert.match(result.warning, /Download.*Druckstatus.*Versionskonflikt/);
    assert.equal(downloads, 1);
});
