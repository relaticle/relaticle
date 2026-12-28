import { request } from './http';
import { showToast, type Toast } from './toast';

export type Question = { title: string; body?: string; submit: string; keep?: string; tone?: 'danger'; run: () => Promise<unknown> };

export const QUESTION_ASKED = 'question-asked';

export const ask = (question: Question) => window.dispatchEvent(new CustomEvent(QUESTION_ASKED, { detail: question }));

export type Change = 'delete' | 'restore' | 'force-delete';

export const changeCompanies = async (url: string, change: Change, ids: string[]) => showToast(await request<Toast>(`${url}/records/${change}`, { method: 'POST', body: { ids } }));
