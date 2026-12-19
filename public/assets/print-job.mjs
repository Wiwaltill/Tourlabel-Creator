// Capture the versions shown in the dialog before expanding copy counts
// or adding a blank label. Each saved case has just one print status.
export function printStatusPlan(items) {
    const rows = items.filter(item => item.id && !item.unsaved && item.can_edit && !item.archived && !item.printed)
        .map(({ id, version }) => ({ id, version }));
    let hint = '';
    if (items.some(item => !item.id || item.unsaved)) {
        hint = 'Speichere das Case zuerst, um den Druckstatus zu ändern.';
    } else if (items.every(item => item.archived)) {
        hint = 'Im Archiv bleibt der Druckstatus unverändert.';
    } else if (items.every(item => item.printed)) {
        hint = items.length === 1 ? 'Dieses Case ist bereits als gedruckt markiert.' : 'Alle Cases sind bereits als gedruckt markiert.';
    } else if (!rows.length) {
        hint = 'Für die offenen Cases fehlen dir die Bearbeitungsrechte.';
    } else if (rows.length !== items.length) {
        hint = 'Nur offene Cases mit Bearbeitungsrecht werden markiert (' + rows.length + ' von ' + items.length + ').';
    }
    return { rows, hint };
}

export async function downloadPdf(pdf, filename, rows, markPrinted) {
    // jsPDF resolves once it has handed the file to the browser.
    await pdf.save(filename, { returnPromise: true });
    if (!rows.length) return;
    try {
        return await markPrinted(rows);
    } catch (error) {
        // A failed status write must not trigger a second download.
        return { warning: 'Der PDF-Download wurde gestartet. Der Druckstatus konnte nicht bestätigt werden. ' + (error.message || String(error)) };
    }
}
