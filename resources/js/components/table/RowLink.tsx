import type { ComponentProps, MouseEvent } from 'react';
import { openForm, type FormEntity } from '../../lib/record-form';
import type { Row } from './types';

type Props = Omit<ComponentProps<'a'>, 'href' | 'onClick'> & { row: Pick<Row, 'id' | 'url'>; form?: FormEntity };

// `form` is set when the record has no page of its own. A click that asks for a new tab still follows the address.
export function RowLink({ row, form, ...props }: Props) {
    const open = (event: MouseEvent) => {
        if (form && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            openForm({ entity: form, record: row.id });
        }
    };

    return <a href={row.url} data-form={form} onClick={open} {...props} />;
}
