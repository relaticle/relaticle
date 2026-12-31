import { router } from '@inertiajs/react';
import { ask, changeRecords } from '../../lib/ask';
import type { Translate } from '../../lib/strings';
import type { RecordPage } from './types';

export const askToDelete = ({ record, urls }: RecordPage, t: Translate) =>
    ask({
        title: t('ui.delete_title', { label: record.name }),
        submit: t('ui.delete'),
        tone: 'danger',
        run: async () => {
            await changeRecords(urls.list, 'delete', [record.id]);
            router.visit(urls.list);
        },
    });

export const askToRestore = ({ record, urls }: RecordPage, t: Translate) =>
    ask({
        title: t('ui.restore_title', { label: record.name }),
        submit: t('ui.restore'),
        run: async () => {
            await changeRecords(urls.list, 'restore', [record.id]);
            router.reload();
        },
    });
