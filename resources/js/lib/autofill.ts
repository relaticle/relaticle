import { request } from './http';
import { showToast, tellFailure, type Toast } from './toast';

export const AUTOFILL_REQUESTED = 'autofill-requested';
export const AUTOFILL_STARTED = 'autofill-started';

// One attribute on every record, one the reader still picks on the ticked records, or every attribute of one record.
export type AutofillRequest = { attribute: string; returnTo: string } | { ids: string[]; onDone: () => void } | { record: string };

export const openAutofill = (request: AutofillRequest) => window.dispatchEvent(new CustomEvent(AUTOFILL_REQUESTED, { detail: request }));

// Without `ids` the attribute is filled on every record that still misses it.
export async function startAutofill(listUrl: string, attribute: string, ids?: string[]) {
    const toasts = await request<Toast[]>(`${listUrl}/autofill`, { method: 'POST', body: { attribute, ids } });

    toasts.forEach(showToast);
}

// Fills one value, or the same value of every ticked row, without asking first.
export async function fillValue(listUrl: string, value: HTMLElement) {
    try {
        await startAutofill(listUrl, value.dataset.valueMenu ?? '', recordsOf(value));
        window.dispatchEvent(new CustomEvent(AUTOFILL_STARTED));
    } catch {
        tellFailure();
    }
}

function recordsOf(value: HTMLElement) {
    const id = value.dataset.valueMenuRecord?.split(':')[1] ?? '';

    if (!value.closest('tr')?.querySelector('input[type=checkbox]:checked')) {
        return [id];
    }

    const ticked = [...value.closest('tbody')!.querySelectorAll<HTMLInputElement>('input[type=checkbox]:checked')].map((box) => box.value);

    return [...new Set([id, ...ticked])];
}
