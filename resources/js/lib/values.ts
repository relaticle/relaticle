import { Refused, request } from './http';
import type { Translate } from './strings';
import { showToast, tellFailure } from './toast';

export type Marks = Record<string, string>;

export const VALUE_WRITTEN = 'value-written';

const VALUE = '[data-value-menu]';

export const frameOf = (value: HTMLElement): HTMLElement => value.closest('td') ?? value;

export const valueAt = (target: EventTarget | null) =>
    target instanceof Element ? (target.closest<HTMLElement>(VALUE) ?? target.closest('td')?.querySelector<HTMLElement>(VALUE) ?? null) : null;

export const valueUrl = (listUrl: string, { dataset }: HTMLElement) => `${listUrl}/values/${dataset.valueMenuRecord}/${dataset.valueMenu}`;

export async function writeValue(url: string, value: string | null, t: Translate) {
    try {
        await request(url, value === null ? { method: 'DELETE' } : { method: 'PUT', body: { value } });
        window.dispatchEvent(new CustomEvent(VALUE_WRITTEN));
    } catch (error) {
        if (error instanceof Refused) {
            showToast({ status: 'danger', title: t('value_menu.not_saved'), body: Object.values(error.errors)[0] });
        } else {
            tellFailure();
        }
    }
}
