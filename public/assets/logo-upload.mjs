// The PDF uses at most 1,354 × 848 pixels at 600 dpi. Keep some headroom
// for the preview without decoding the full source on each visit.
export async function prepareLogo(file, maxBytes) {
    const bitmap = await createImageBitmap(file);
    try {
        const longest = Math.max(bitmap.width, bitmap.height);
        if (longest <= 2048 && file.size <= maxBytes) return null;

        const canvas = document.createElement('canvas');
        for (let edge = Math.min(2048, longest); ; edge = Math.floor(edge * 0.8)) {
            canvas.width = Math.max(1, Math.round(bitmap.width * edge / longest));
            canvas.height = Math.max(1, Math.round(bitmap.height * edge / longest));
            const context = canvas.getContext('2d');
            context.imageSmoothingQuality = 'high';
            context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, file.type, 0.96));
            if (!blob) throw new Error('Das Logo konnte nicht verarbeitet werden.');
            if (blob.size <= maxBytes) return { blob, width: canvas.width, height: canvas.height };
            if (edge <= 1024) return null;
        }
    } finally {
        bitmap.close();
    }
}

function setupLogoUpload(form) {
    const maxBytes = Number(form.dataset.logoLimit);
    const save = form.querySelector('button[type=submit], button:not([type])');
    const pending = new Set();
    form.addEventListener('submit', event => {
        if (pending.size) event.preventDefault();
    });

    for (const input of form.querySelectorAll('input[type=file]')) {
        const status = input.closest('div').querySelector('[data-logo-status]');
        let prepared;
        form.addEventListener('reset', () => {
            prepared = null;
            input.setCustomValidity('');
            status.hidden = true;
        });
        form.addEventListener('formdata', ({ formData }) => {
            if (prepared && prepared.file === input.files[0]) {
                const { blob } = prepared;
                formData.set(input.name, blob, 'logo.' + blob.type.split('/')[1]);
            }
        });
        input.addEventListener('change', async () => {
            const file = input.files[0];
            prepared = null;
            status.hidden = true;
            input.setCustomValidity('');
            if (!file || !['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) return;
            pending.add(file);
            save.disabled = true;
            status.hidden = false;
            status.textContent = 'Logo wird vorbereitet …';
            try {
                const result = await prepareLogo(file, maxBytes);
                if (file !== input.files[0]) return;
                if (result) {
                    prepared = { file, blob: result.blob };
                    status.textContent = 'Für den Upload auf ' + result.width + ' × ' + result.height + ' Pixel angepasst.';
                } else {
                    status.hidden = true;
                }
            } catch {
                // A decoder may be unavailable. The server also validates original uploads.
                if (file === input.files[0]) status.hidden = true;
            } finally {
                pending.delete(file);
                save.disabled = pending.size > 0;
                if (file === input.files[0] && !prepared && file.size > maxBytes) {
                    status.hidden = false;
                    status.textContent = 'Das Logo ist für den Upload zu groß. Bitte wähle eine kleinere Datei.';
                    input.setCustomValidity(status.textContent);
                }
            }
        });
    }
}

if (typeof createImageBitmap === 'function') {
    globalThis.document?.querySelectorAll('form[data-logo-limit]').forEach(setupLogoUpload);
}
