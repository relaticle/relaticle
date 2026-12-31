import { useEffect } from 'react';
import { correctAnswers, writeAddress } from './address';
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

        return correctAnswers((answered) => {
            const open = openedIn(window.location.href, entity);

            if (open) {
                answered.searchParams.set(entity, open);
            } else {
                answered.searchParams.delete(entity);
            }

            return answered;
        });
    }, [entity, isKept]);

    return () => write(null);
}
