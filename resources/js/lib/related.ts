import { request } from './http';
import type { Translate } from './strings';
import { showToast } from './toast';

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
