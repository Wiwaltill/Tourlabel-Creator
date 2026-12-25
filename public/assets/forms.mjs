export async function postForm(data) {
    const done=globalThis.PortalUI?.busy(globalThis.document?.activeElement?.closest('form,button'));
    try {
    const response = await fetch('index.php', { method: 'POST', body: data });
    if (!response.headers.get('content-type')?.includes('application/json')) {
        throw new Error('Die Sitzung oder Verbindung wurde unterbrochen. Sichere deine Eingaben vor dem Neuladen.');
    }
    const result = await response.json();
    if (!response.ok) throw new Error(result.error);
    return result;
    } finally { done?.(); }
}

export function itemText({quantity, description}) {
    return (quantity === null ? '' : quantity + 'x ') + description.trim();
}
