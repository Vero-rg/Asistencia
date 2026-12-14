/**
 * Small helpers to talk to the Laravel endpoints backing the users island.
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

export async function sendDelete(url) {
    const response = await fetch(url, {
        method: 'DELETE',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken(),
        },
    });

    return parseResponse(response);
}

/**
 * Friendly message for unexpected error responses.
 */
export function errorMessage(response, fallback) {
    if (response.status === 419) {
        return 'Tu sesión expiró. Recarga la página e inténtalo de nuevo.';
    }

    return response.data?.message ?? fallback;
}
