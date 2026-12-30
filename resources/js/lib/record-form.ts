export type FormEntity = 'company' | 'people' | 'opportunity' | 'task' | 'note';
export type FormRequest = { entity: FormEntity; record?: string; owner?: { entity: FormEntity; id: string } };

export const FORM_REQUESTED = 'record-form-requested';

export const openForm = (request: FormRequest) => window.dispatchEvent(new CustomEvent(FORM_REQUESTED, { detail: request }));
