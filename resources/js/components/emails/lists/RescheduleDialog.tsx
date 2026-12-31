import { useState } from 'react';
import { toDay } from '../../../lib/days';
import { Refused } from '../../../lib/http';
import { useStrings } from '../../../lib/strings';
import { tellFailure } from '../../../lib/toast';
import { Dialog } from '../../Dialog';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { DateControl } from '../../form/DateControl';
import type { FormField } from '../../form/types';
import type { OutboxRow } from './types';
import type { EmailLists } from './useEmailLists';

const NAME = 'scheduled_for';
const ID = 'reschedule';

export default function RescheduleDialog({ row: { id, scheduled }, lists, onClose }: { row: OutboxRow; lists: EmailLists; onClose: () => void }) {
    const t = useStrings();
    const [at, setAt] = useState(scheduled.value);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    const field: FormField = { name: NAME, label: t('outbox.actions.reschedule_field'), type: 'date-time', required: true };

    const save = async () => {
        setBusy(true);

        try {
            await lists.change([], `outbox/${id}`, { method: 'PUT', body: { [NAME]: at } });
            onClose();
        } catch (failure) {
            if (failure instanceof Refused) {
                setError(failure.errors[NAME]);
            } else {
                tellFailure();
            }

            setBusy(false);
        }
    };

    return (
        <Dialog heading={t('outbox.actions.reschedule')} submit={t('outbox.actions.reschedule')} busy={busy} onSubmit={() => void save()} onClose={onClose}>
            <Field data-invalid={error ? true : undefined}>
                <FieldLabel id={`${ID}-label`} htmlFor={ID}>
                    <span>
                        {field.label}
                        <sup aria-hidden="true" className="text-destructive">
                            *
                        </sup>
                    </span>
                </FieldLabel>
                <DateControl id={ID} field={field} value={at} error={error} errors={{}} hasTime earliest={toDay(new Date())} onChange={setAt} />
                {error && <FieldError id={`${ID}-error`}>{error}</FieldError>}
            </Field>
        </Dialog>
    );
}
