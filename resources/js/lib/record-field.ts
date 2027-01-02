import { router } from '@inertiajs/react';
import type { Country, FormField } from '../components/form/types';
import { Failed, Refused, request } from './http';
import { showToast, tellProblem } from './toast';
import { VALUE_WRITTEN } from './values';

// What an editor opens with. `seen` tells the server which value the member changes.
export type OpenedField = { field: FormField; value: unknown; countries: Country[]; seen: string };

export const fieldUrl = (record: string, field: string) => `${record}/fields/${field}`;

// Resolves once the page shows what the record holds now.
const readAgain = () =>
    new Promise<void>((resolve) => {
        const stopListening = router.on('finish', ({ detail: { visit } }) => {
            if (!visit.cancelled) {
                stopListening();
                resolve();
            }
        });

        window.dispatchEvent(new CustomEvent(VALUE_WRITTEN));
    });

// Someone changed or deleted the record, or took away the right to edit it, so the page shows something old.
async function tellOverdue(failure: unknown) {
    const reason = failure instanceof Refused ? failure.errors.record : undefined;

    if (reason) {
        showToast({ status: 'warning', title: reason });
    } else if (failure instanceof Failed && [403, 404].includes(failure.status)) {
        tellProblem(failure);
    } else {
        throw failure;
    }

    await readAgain();

    return null;
}

let opening: AbortController | undefined;

// Answers null when there is nothing to open: the member opened another field meanwhile, or has been told why.
export async function openField(url: string): Promise<OpenedField | null> {
    opening?.abort();
    const { signal } = (opening = new AbortController());

    try {
        return await request<OpenedField>(url, { signal });
    } catch (failure) {
        return signal.aborted ? null : tellOverdue(failure);
    }
}

// Answers the value as the record holds it now, or null when the change came too late and the member has been told why.
export async function saveField(url: string, value: unknown, seen: string): Promise<string | null> {
    try {
        const saved = await request<{ seen: string }>(url, { method: 'PUT', body: { value, seen } });

        await readAgain();

        return saved.seen;
    } catch (failure) {
        return tellOverdue(failure);
    }
}

// A link that a member agreed to take from another record goes along with that answer.
export function answerOf({ asksBeforeMoving }: FormField, value: unknown, confirmed: string[]) {
    const moved = asksBeforeMoving && Array.isArray(value) ? confirmed.filter((id) => value.includes(id)) : [];

    return moved.length > 0 ? { ids: value, confirmed: moved } : (value ?? null);
}
