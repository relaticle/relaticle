export type FormEntity = 'company' | 'people' | 'opportunity' | 'task' | 'note';
export type Card = { view: string | null; field: string; column: string | null; isFixed: boolean };
export type FormRequest = { entity: FormEntity; record?: string; owner?: { entity: FormEntity; id: string }; card?: Card };

export const FORM_REQUESTED = 'record-form-requested';

export const openForm = (request: FormRequest) => window.dispatchEvent(new CustomEvent(FORM_REQUESTED, { detail: request }));
