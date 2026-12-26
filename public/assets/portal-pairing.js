(() => {
    if (window.portalPairingInstalled) return;
    window.portalPairingInstalled = true;
    const replaceWizard = (section, doc) => {
        const next = doc.querySelector('[data-portal-pairing]');
        if (!next) throw Error();
        section.replaceWith(next);
        if (next.dataset.client) {
            const container = next.closest('section.card') || next.parentElement;
            for (const input of container.querySelectorAll('input')) {
                if (['portal_url', 'issuer'].includes(input.name) && !input.value) input.value = next.dataset.issuer;
                if (['client_id', 'client', 'portal_client'].includes(input.name) && !input.value) input.value = next.dataset.client;
                if (['portal_key', 'key', 'secret'].includes(input.name)) input.required = false;
            }
        }
        return next;
    };
    window.addEventListener('focus', async () => {
        const section = document.querySelector('[data-portal-pairing][data-pending="1"]');
        if (!section || section.querySelector('[aria-busy="true"]')) return;
        try {
            const response = await fetch(section.dataset.return, {credentials: 'same-origin', cache: 'no-store'});
            if (response.ok) replaceWizard(section, new DOMParser().parseFromString(await response.text(), 'text/html'));
        } catch { /* Keep the editable page; explicit actions still provide feedback. */ }
    });
    document.addEventListener('submit' , async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-pairing-form]')) return;
        event.preventDefault(); event.stopImmediatePropagation();
        if (form.dataset.busy) return;
        const section = form.closest('[data-portal-pairing]');
        const data = new FormData(form);
        if (event.submitter?.name) data.set(event.submitter.name, event.submitter.value);
        form.dataset.busy = '1'; form.setAttribute('aria-busy', 'true');
        const buttons = [...form.querySelectorAll('button')]; buttons.forEach(b => b.disabled = true);
        try {
            const response = await fetch(new URL(form.getAttribute('action') || location.href, location.href), {method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store'});
            if (!response.ok || new URL(response.url).origin !== location.origin) throw Error();
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            // Only the wizard changes; unrelated form drafts and file selections stay in place.
            const next = replaceWizard(section, doc);
            const focus = next.querySelector('[role="alert"], [role="status"], a.btn, input, button');
            if (focus) { if (!focus.matches('a,input,button')) focus.tabIndex = -1; focus.focus({preventScroll: true}); }
        } catch {
            const message = document.createElement('p'); message.className = 'text-danger'; message.role = 'alert';
            message.textContent = 'Die Einrichtung konnte nicht aktualisiert werden. Deine anderen Eingaben bleiben erhalten. Prüfe vor einem erneuten Versuch die Verbindungseinstellungen.';
            section.append(message);
        } finally { delete form.dataset.busy; form.removeAttribute('aria-busy'); buttons.forEach(b => b.disabled = false); }
    }, true);
})();
