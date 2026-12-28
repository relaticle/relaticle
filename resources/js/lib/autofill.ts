export const AUTOFILL_REQUESTED = 'autofill-requested';

// One attribute on every company, one the reader still picks on the ticked companies, or every attribute of one company.
export type AutofillRequest = { attribute: string } | { ids: string[]; onDone: () => void } | { company: string };

export const openAutofill = (request: AutofillRequest) => window.dispatchEvent(new CustomEvent(AUTOFILL_REQUESTED, { detail: request }));
