import { useState } from 'react';
import { Refused, request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { Dialog } from '../Dialog';
import { LevelCards } from './LevelCards';
import type { AccessForm } from './types';

type Props = { url: string; form: AccessForm; onSent: () => void; onClose: () => void };

export function RequestDialog({ url, form: { owner, subject, context, levels }, onSent, onClose }: Props) {
    const t = useStrings();
    const [tier, setTier] = useState(levels.length === 1 ? levels[0]!.value : null);
    const [error, setError] = useState<string>();
    const [isBusy, setIsBusy] = useState(false);

    const send = async () => {
        setIsBusy(true);

        try {
            showToast(await request<Toast>(`${url}/requests`, { method: 'POST', body: { tier } }));
            onSent();
            onClose();
        } catch (failure) {
            if (failure instanceof Refused) {
                setError(failure.errors.tier);
            } else {
                tellFailure();
            }
        } finally {
            setIsBusy(false);
        }
    };

    return (
        <Dialog
            heading={t('record_emails.actions.request_access.modal_heading')}
            description={t('record_emails.actions.request_access.scope')}
            submit={t('record_emails.actions.request_access.submit')}
            width="lg"
            busy={isBusy}
            onSubmit={() => void send()}
            onClose={onClose}
        >
            <div className="flex flex-col gap-1 text-sm wrap-anywhere">
                <p className="font-medium">{t('record_emails.actions.request_access.recipient', { name: owner })}</p>
                {subject !== null && <p>{subject}</p>}
                <p className="text-muted-foreground">{context}</p>
            </div>
            <LevelCards label={t('record_emails.fields.tier_requested.label')} levels={levels} value={tier} error={error} onChange={setTier} />
        </Dialog>
    );
}
