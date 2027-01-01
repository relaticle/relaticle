import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FieldError } from '@/components/ui/field';
import type { FormEntity } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { Dialog } from '../Dialog';
import { Picker } from '../form/Picker';
import type { FormOption } from '../form/types';
import { useRecordSearch } from '../form/useRecordSearch';

type Props = {
    optionsUrl: string;
    types: FormEntity[];
    title: string;
    submit: string;
    // Offers one record after another of those this record lacks, instead of any record once.
    lackedBy?: string;
    onAttach: (id: string) => Promise<void>;
    onClose: () => void;
};

export function AttachDialog({ optionsUrl, types, title, submit, lackedBy, onAttach, onClose }: Props) {
    const t = useStrings();
    const id = useId();
    const { found, status, search, forget } = useRecordSearch(optionsUrl, types, { unlinked: lackedBy ?? '' });
    const [chosen, setChosen] = useState<FormOption[]>([]);
    const [isBusy, setIsBusy] = useState(false);
    const [isMissing, setIsMissing] = useState(false);
    const label = t('ui.attach_record');

    const attach = async (startsAnother: boolean) => {
        const [picked] = chosen;

        if (!picked) {
            setIsMissing(true);
            document.getElementById(id)?.focus();

            return;
        }

        setIsBusy(true);

        try {
            await onAttach(picked.id);
            setChosen([]);
            forget();

            if (!startsAnother) {
                onClose();
            }
        } catch {
            tellFailure();
        } finally {
            setIsBusy(false);
        }
    };

    return (
        <Dialog
            heading={title}
            submit={submit}
            width="lg"
            busy={isBusy}
            footer={
                lackedBy && (
                    <Button variant="outline" disabled={isBusy} focusableWhenDisabled tabIndex={0} className="max-sm:h-11 max-sm:text-base" onClick={() => void attach(true)}>
                        {t('ui.attach_another')}
                    </Button>
                )
            }
            onSubmit={() => void attach(false)}
            onClose={onClose}
        >
            <Field data-invalid={isMissing || undefined}>
                <Picker
                    id={id}
                    name={label}
                    label={label}
                    options={found}
                    chosen={chosen}
                    placeholder={t('ui.attach_choose')}
                    searchLabel={`${label}: ${t('ui.search')}`}
                    empty={t(`form.${status === 'ready' ? 'no_results' : status}`)}
                    invalid={isMissing}
                    describedBy={isMissing ? `${id}-error` : undefined}
                    onChange={(picked) => {
                        setChosen(picked);
                        setIsMissing(false);
                    }}
                    onOpen={() => search('', 0)}
                    onSearch={search}
                    isSearching={status === 'loading'}
                />
                {isMissing && <FieldError id={`${id}-error`}>{t('ui.attach_required')}</FieldError>}
            </Field>
        </Dialog>
    );
}
