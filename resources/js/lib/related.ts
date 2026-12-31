import { useEffect, useState } from 'react';
import { request } from './http';
import type { Translate } from './strings';
import { showToast, tellFailure } from './toast';
import { VALUE_WRITTEN } from './values';
import { useWindowEvent } from './window-event';

export const RELATED_CHANGED = 'related-changed';

// Something linked to the open record was made, changed or removed.
export const tellRelatedChanged = () => window.dispatchEvent(new CustomEvent(RELATED_CHANGED));

// Where the records are found that a record can be linked to.
export const optionsUrl = (record: string) => `${record.slice(0, record.lastIndexOf('/'))}/options`;

// Where a task is ticked on the page of a record it is linked to.
export const tickUrl = (record: string, task: string) => `${record}/tasks/${task}/tick`;

// Without a status the task goes to the first open one.
export const reopenTask = async (url: string, status?: string) => {
    await request(url, { method: 'DELETE', body: status === undefined ? undefined : { status } });
    tellRelatedChanged();
};

export const completeTask = async (url: string, t: Translate) => {
    const { previous } = await request<{ previous: string }>(url, { method: 'POST' });

    tellRelatedChanged();
    showToast({ status: 'success', title: t('ui.task_completed'), action: { label: t('ui.undo'), run: () => void reopenTask(url, previous).catch(tellFailure) } });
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
