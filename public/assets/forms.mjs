export async function postForm(data) {
    const response = await fetch('index.php', { method: 'POST', body: data });
    if (!response.headers.get('content-type')?.includes('application/json')) {
        throw new Error('Die Sitzung oder Verbindung wurde unterbrochen. Sichere deine Eingaben vor dem Neuladen.');
    }
    const result = await response.json();
    if (!response.ok) throw new Error(result.error);
    return result;
}

export function itemText({quantity, description}) {
    return (quantity === null ? '' : quantity + 'x ') + description.trim();
}
