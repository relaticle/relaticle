import { useEffect, useState } from 'react';
import { request } from './http';
import type { Translate } from './strings';
import { showToast, tellFailure } from './toast';
import { VALUE_WRITTEN } from './values';
import { useWindowEvent } from './window-event';

export const RELATED_CHANGED = 'related-changed';

// Something linked to the open company was made, changed or removed.
export const tellRelatedChanged = () => window.dispatchEvent(new CustomEvent(RELATED_CHANGED));

const tick = (company: string, task: string) => `${company}/tasks/${task}/tick`;

// Without a status the task goes to the first open one.
export const reopenTask = async (company: string, task: string, status?: string) => {
    await request(tick(company, task), { method: 'DELETE', body: status === undefined ? undefined : { status } });
    tellRelatedChanged();
};

export const completeTask = async (company: string, task: string, t: Translate) => {
    const { previous } = await request<{ previous: string }>(tick(company, task), { method: 'POST' });

    tellRelatedChanged();
    showToast({ status: 'success', title: t('ui.task_completed'), action: { label: t('ui.undo'), run: () => void reopenTask(company, task, previous) } });
};

// Reads what a tab shows, and reads it again after a change. The old answer stays until the new one is here.
export function useRelated<Answer>(url: string) {
    const [answer, setAnswer] = useState<Answer | null>(null);
    const [status, setStatus] = useState<'loading' | 'ready' | 'failed'>('loading');
    const [round, setRound] = useState(0);
    const read = () => setRound((count) => count + 1);

    useWindowEvent(RELATED_CHANGED, read);
    useWindowEvent(VALUE_WRITTEN, read);

    useEffect(() => {
        const load = new AbortController();

        setStatus('loading');
        request<Answer>(url, { signal: load.signal })
            .then((found) => {
                setAnswer(found);
                setStatus('ready');
            })
            .catch(() => {
                if (!load.signal.aborted) {
                    setStatus('failed');
                    tellFailure();
                }
            });

        return () => load.abort();
    }, [url, round]);

    return { answer, status, read };
}
