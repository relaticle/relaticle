import { router } from '@inertiajs/react';
import { continueSession, tellSessionOver } from './session';

export class Refused extends Error {
    constructor(readonly errors: Record<string, string>) {
        super('The server refused the values.');
    }
}

// The member has been told already.
export class Told extends Error {}

// The server answered, but without what was asked for.
export class Failed extends Error {
    constructor(
        readonly status: number,
        message: string,
    ) {
        super(message);
    }
}

type Options = { method?: 'GET' | 'POST' | 'PUT' | 'DELETE'; body?: object; signal?: AbortSignal };

export const csrfToken = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

// A page read ahead of its click may show what was true before a change.
export const forgetPagesAhead = () => router.flushAll();

export async function request<Answer>(url: string, { method = 'GET', body, signal }: Options = {}): Promise<Answer> {
    const isUpload = body instanceof FormData;
    const response = await fetch(url, {
        method,
        signal,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), ...(body && !isUpload ? { 'Content-Type': 'application/json' } : {}) },
        body: isUpload ? body : body && JSON.stringify(body),
    });

    if (method !== 'GET') {
        forgetPagesAhead();
    }

    if (response.status === 401) {
        tellSessionOver();

        throw new Told();
    }

    if (response.status === 419) {
        window.location.reload();
    }

    continueSession();

    if (response.status === 422 || response.status === 429) {
        const { errors = {} } = (await response.json()) as { errors?: Record<string, string[]> };

        throw new Refused(Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0] ?? ''])));
    }

    if (!response.ok) {
        throw new Failed(response.status, `${method} ${url} answered ${response.status}.`);
    }

    return (await response.json()) as Answer;
}
