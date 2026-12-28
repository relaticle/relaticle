export class Refused extends Error {
    constructor(readonly errors: Record<string, string>) {
        super('The server refused the values.');
    }
}

type Options = { method?: 'GET' | 'POST' | 'PUT' | 'DELETE'; body?: object; signal?: AbortSignal };

export const csrfToken = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export async function request<Answer>(url: string, { method = 'GET', body, signal }: Options = {}): Promise<Answer> {
    const isUpload = body instanceof FormData;
    const response = await fetch(url, {
        method,
        signal,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), ...(body && !isUpload ? { 'Content-Type': 'application/json' } : {}) },
        body: isUpload ? body : body && JSON.stringify(body),
    });

    if (response.status === 401 || response.status === 419) {
        window.location.reload();
    }

    if (response.status === 422) {
        const { errors = {} } = (await response.json()) as { errors?: Record<string, string[]> };

        throw new Refused(Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0] ?? ''])));
    }

    if (!response.ok) {
        throw new Error(`${method} ${url} answered ${response.status}.`);
    }

    return (await response.json()) as Answer;
}
