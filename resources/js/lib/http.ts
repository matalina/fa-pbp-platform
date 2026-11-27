/**
 * Small JSON requests outside Inertia (drafts, preview lookups, uploads),
 * sending Laravel's CSRF token from its XSRF-TOKEN cookie.
 */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export async function requestJson<T>(
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    url: string,
    body?: Record<string, unknown> | FormData,
): Promise<T> {
    const isForm = body instanceof FormData;
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
        },
        ...(method !== 'GET' && body
            ? { body: isForm ? body : JSON.stringify(body) }
            : {}),
    });

    if (!response.ok) {
        const data = (await response.json().catch(() => ({}))) as {
            message?: string;
            errors?: Record<string, string[]>;
        };
        const first = data.errors
            ? Object.values(data.errors)[0]?.[0]
            : undefined;

        throw new Error(
            first ?? data.message ?? `Request failed (${response.status})`,
        );
    }

    return (await response.json()) as T;
}
