// Only replace the directory. Keep the local account form and unsaved access changes intact.
const directory = document.getElementById('portal-directory');
let loading = false;

function editing() {
    if (directory.contains(document.activeElement) || directory.querySelector('details[open]')) return true;
    return [...directory.querySelectorAll('select, input')].some(control => {
        if (control.options) return [...control.options].some(option => option.selected !== option.defaultSelected);
        if (control.type === 'checkbox') return control.checked !== control.defaultChecked;
        return control.value !== control.defaultValue;
    });
}

async function refresh(reason) {
    if (loading || document.hidden || editing()) return;
    loading = true;
    const done=window.PortalUI?.busy(directory);
    try {
        const response = await fetch(location.href, {
            headers: { 'X-Directory-Refresh': reason }, cache: 'no-store', redirect: 'error',
        });
        if (!response.ok) return;
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = page.getElementById('portal-directory');
        if (next && !directory.isEqualNode(next) && !editing()) {
            if(window.PortalUI) window.PortalUI.morph(directory,next);
            else directory.replaceChildren(...next.childNodes);
        }
    } catch {
        // Keep the last working list until the next successful refresh.
    } finally {
        loading = false; done?.();
    }
}

if (directory) {
    window.addEventListener('focus', () => refresh('focus'));
    document.addEventListener('visibilitychange', () => refresh('focus'));
    setInterval(() => refresh('poll'), 15000);
}
