import { router } from '@inertiajs/react';
import { pageRequest, type Options } from './page-request';
import { continueSession, tellSessionOver } from './session';
import { tellOutdated } from './version';

export class Refused extends Error {
    constructor(readonly errors: Record<string, string>) {
        super('The server refused the values.');
    }
}

// A field also shows what is wrong with one of its parts, such as `files.0`.
export const errorOf = (errors: Record<string, string>, field: string) => errors[field] ?? Object.entries(errors).find(([name]) => name.startsWith(`${field}.`))?.[1];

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

// A page read ahead of its click may show what was true before a change.
export const forgetPagesAhead = () => router.flushAll();

export async function request<Answer>(url: string, options: Options = {}): Promise<Answer> {
    const { method = 'GET' } = options;
    const response = await pageRequest(url, options);

    if (method !== 'GET') {
        forgetPagesAhead();
    }

    if (response.status === 401 || response.status === 419) {
        tellSessionOver();

        throw new Told();
    }

    if (response.status === 410) {
        tellOutdated();

        throw new Told();
    }

    continueSession();

    if (response.status === 422 || response.status === 429) {
        const { errors } = (await response.json()) as { errors?: Record<string, string[]> };

        if (errors) {
            throw new Refused(Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0] ?? ''])));
        }
    }

    // The change is in, and the page it leads to was not asked for.
    if (response.type === 'opaqueredirect') {
        return undefined as Answer;
    }

    if (!response.ok) {
        throw new Failed(response.status, `${method} ${url} answered ${response.status}.`);
    }

    return (await response.json()) as Answer;
}
