import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { writeAddress } from './address';
import { FORM_REQUESTED, openForm, type FormEntity, type FormRequest } from './record-form';
import { useWindowEvent } from './window-event';

const openedIn = (address: string, entity: FormEntity) => new URL(address, window.location.origin).searchParams.get(entity);

// The open form of a record that has no page of its own stays in the address as `?task=<id>`, so a link or a reload opens it again.
export function useFormInAddress(entity: FormEntity, isKept: boolean) {
    const write = (record: string | null) => isKept && writeAddress({ [entity]: record });

    useWindowEvent<FormRequest>(FORM_REQUESTED, (asked) => write((asked.entity === entity && asked.record) || null));

    useEffect(() => {
        if (!isKept) {
            return;
        }

        const record = openedIn(window.location.href, entity);

        if (record) {
            openForm({ entity, record });
        }

        // An answer still on its way was asked for under the address of before.
        return router.on('beforeUpdate', ({ detail }) => {
            const url = new URL(detail.page.url, window.location.origin);
            const open = openedIn(window.location.href, entity);

            if (open) {
                url.searchParams.set(entity, open);
            } else {
                url.searchParams.delete(entity);
            }

            detail.page.url = `${url.pathname}${url.search}${url.hash}`;
        });
    }, [entity, isKept]);

    return () => write(null);
}
