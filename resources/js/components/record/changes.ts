import { router } from '@inertiajs/react';
import { ask, changeCompanies } from '../../lib/ask';
import type { Translate } from '../../lib/strings';
import type { CompanyPage } from './types';

export const askToDelete = ({ company, urls }: CompanyPage, t: Translate) =>
    ask({
        title: t('ui.delete_title', { label: company.name }),
        submit: t('ui.delete'),
        tone: 'danger',
        run: async () => {
            await changeCompanies(urls.list, 'delete', [company.id]);
            router.visit(urls.list);
        },
    });

export const askToRestore = ({ company, urls }: CompanyPage, t: Translate) =>
    ask({
        title: t('ui.restore_title', { label: company.name }),
        submit: t('ui.restore'),
        run: async () => {
            await changeCompanies(urls.list, 'restore', [company.id]);
            router.reload();
        },
    });
