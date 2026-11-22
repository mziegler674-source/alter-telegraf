// JSON-POST mit CSRF-Token.
//
// Die oeffentlichen Seiten haben keine Sitzung und kein Cookie. Das Token
// wird erst geholt, wenn ein Gast wirklich etwas abschickt (GET
// /api/csrf-token startet die Sitzung). Seiten mit Sitzung (Verwaltung)
// bringen das Token im <meta name="csrf-token"> schon mit.
let token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || null;

async function fetchToken() {
    const response = await fetch('/api/csrf-token', {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        cache: 'no-store',
    });
    if (!response.ok) throw new Error('csrf');
    token = (await response.json()).token;
}

function send(url, body) {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': token,
        },
        body: JSON.stringify(body),
    });
}

/**
 * Aufruf der Verwaltungs-API wie fetch() in der Quelle, mit CSRF-Token fuer
 * schreibende Methoden. body: Objekt (als JSON) oder FormData.
 * Liefert die Response; bei 419 (Sitzung abgelaufen) einmal neuer Versuch.
 */
export async function api(url, { method = 'GET', body } = {}) {
    const write = method !== 'GET' && method !== 'HEAD';
    if (write && !token) await fetchToken();

    const run = () => {
        const headers = { Accept: 'application/json' };
        let payload;
        if (body instanceof FormData) {
            payload = body;
        } else if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
            payload = JSON.stringify(body);
        }
        if (write) headers['X-CSRF-TOKEN'] = token;
        return fetch(url, { method, credentials: 'same-origin', headers, body: payload, cache: 'no-store' });
    };

    let response = await run();
    if (write && response.status === 419) {
        await fetchToken();
        response = await run();
    }
    return response;
}

/** POST mit JSON; bei abgelaufener Sitzung (419) einmal mit neuem Token. */
export async function postJson(url, body) {
    if (!token) await fetchToken();
    let response = await send(url, body);
    if (response.status === 419) {
        await fetchToken();
        response = await send(url, body);
    }
    return response;
}
