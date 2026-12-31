import type { Toast } from '../../lib/toast';

export type Cost = { body: string; credits: string | null };
export type Quote = Cost & { refusal: Toast | null };
export type Choices = { refusal: Toast | null; attributes: { id: string; name: string; isRunnable: boolean }[] };
export type RecordQuote = Cost & { items: { name: string; filled: boolean; level: string | null; reasoning: string | null; sources: string[] }[] };

export type Variable = { path: string; label: string; icon: string; children?: Variable[] };
export type AutofillType = { value: 'web_agent' | 'prompt_completion' | 'summarize' | 'classify'; label: string; description: string; icon: string; placeholder: string; help: string };
export type Setting = { type?: AutofillType['value']; prompt?: string | null; confidence?: boolean; new_options?: boolean; every_attribute?: true };
export type Settings = { setting: Setting; types: AutofillType[]; variables: Variable[]; limits: { prompt: number; fallback: number } };
