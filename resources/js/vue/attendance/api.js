/**
 * Helpers to talk to the attendance clock endpoints.
 */

export function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function parseResponse(response) {
    let data = null;

    try {
        data = await response.json();
    } catch (error) {
        data = null;
    }

    return { ok: response.ok, status: response.status, data };
}

export async function sendJson(url, payload) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify(payload),
    });

    return parseResponse(response);
}

export async function fetchJson(url) {
    const response = await fetch(url, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    return parseResponse(response);
}

export function errorMessage(response, fallback) {
    if (response.status === 419) {
        return 'Tu sesión expiró. Recarga la página e inténtalo de nuevo.';
    }

    const validationMessage = Object.values(response.data?.errors ?? {})[0]?.[0];

    return response.data?.message ?? validationMessage ?? fallback;
}
