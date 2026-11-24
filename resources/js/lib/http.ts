/**
 * Small JSON helpers for endpoints that feed widgets (search-as-you-type,
 * inline create) rather than pages. Page navigation and forms use Inertia.
 */

export class HttpError extends Error {
    constructor(
        public readonly status: number,
        public readonly body: unknown,
    ) {
        super(`Request failed with status ${status}`);
    }

    /** The first Laravel validation message, if this was a 422. */
    get validationMessage(): string | null {
        const errors = (
            this.body as { errors?: Record<string, string[]> } | null
        )?.errors;

        return errors ? (Object.values(errors)[0]?.[0] ?? null) : null;
    }
}

function xsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

async function request<T>(url: string, init: RequestInit): Promise<T> {
    const token = xsrfToken();
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...init,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(init.body ? { 'Content-Type': 'application/json' } : {}),
            ...(token ? { 'X-XSRF-TOKEN': token } : {}),
        },
    });

    const body: unknown = await response.json().catch(() => null);

    if (!response.ok) {
        throw new HttpError(response.status, body);
    }

    return body as T;
}

export function getJson<T>(url: string, signal?: AbortSignal): Promise<T> {
    return request<T>(url, { method: 'GET', signal });
}

export function postJson<T>(url: string, data: unknown): Promise<T> {
    return request<T>(url, { method: 'POST', body: JSON.stringify(data) });
}

export function deleteJson<T>(url: string, data: unknown): Promise<T> {
    return request<T>(url, { method: 'DELETE', body: JSON.stringify(data) });
}

export function isAbortError(error: unknown): boolean {
    return error instanceof DOMException && error.name === 'AbortError';
}
