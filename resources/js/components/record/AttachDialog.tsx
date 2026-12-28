import { useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { Dialog } from '../Dialog';
import { Picker } from '../form/Picker';
import type { FormOption } from '../form/types';
import type { CompanyPage, RelatedTableInfo } from './types';

const TYPING_DELAY = 250;

type Props = { company: CompanyPage['company']; entity: RelatedTableInfo['entity']; title: string; onAttach: (id: string) => Promise<void>; onClose: () => void };

export function AttachDialog({ company, entity, title, onAttach, onClose }: Props) {
    const t = useStrings();
    const id = useId();
    const [found, setFound] = useState<FormOption[]>([]);
    const [chosen, setChosen] = useState<FormOption[]>([]);
    const [state, setState] = useState<'loading' | 'failed' | 'no_results'>('loading');
    const [isBusy, setIsBusy] = useState(false);
    const running = useRef<{ timer?: number; load?: AbortController }>({});
    const label = t('ui.attach_record');

    const search = (text: string, delay = TYPING_DELAY) => {
        clearTimeout(running.current.timer);
        running.current.load?.abort();
        setState('loading');
        running.current.timer = window.setTimeout(async () => {
            const load = (running.current.load = new AbortController());
            const query = new URLSearchParams([
                ['types[]', entity],
                ['search', text],
                ['unlinked', company.id],
            ]);

            try {
                setFound(await request<FormOption[]>(`${company.url.slice(0, company.url.lastIndexOf('/'))}/options?${query}`, { signal: load.signal }));
                setState('no_results');
            } catch {
                if (!load.signal.aborted) {
                    setFound([]);
                    setState('failed');
                }
            }
        }, delay);
    };

    const attach = async (startsAnother: boolean) => {
        const [record] = chosen;

        if (!record) {
            document.getElementById(id)?.focus();

            return;
        }

        setIsBusy(true);

        try {
            await onAttach(record.id);
            setChosen([]);
            setFound([]);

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
            submit={t('ui.attach')}
            width="lg"
            busy={isBusy}
            footer={
                <Button variant="outline" disabled={isBusy} focusableWhenDisabled tabIndex={0} className="max-sm:h-11 max-sm:text-base" onClick={() => void attach(true)}>
                    {t('ui.attach_another')}
                </Button>
            }
            onSubmit={() => void attach(false)}
            onClose={onClose}
        >
            <Picker
                id={id}
                name={label}
                label={label}
                options={found}
                chosen={chosen}
                placeholder={t('ui.attach_choose')}
                searchLabel={`${label}: ${t('ui.search')}`}
                empty={t(`form.${state}`)}
                onChange={setChosen}
                onOpen={() => search('', 0)}
                onSearch={search}
            />
        </Dialog>
    );
}
