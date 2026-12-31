import { useState } from 'react';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { Dialog } from '../Dialog';

export function KeepAccount({ url, onClose }: { url: string; onClose: () => void }) {
    const t = useStrings();
    const [isBusy, setIsBusy] = useState(false);

    const keep = async () => {
        setIsBusy(true);

        try {
            const { url: home } = await request<{ url: string }>(url, { method: 'DELETE' });

            window.location.assign(home);
        } catch {
            tellFailure();
            setIsBusy(false);
        }
    };

    return (
        <Dialog
            heading={t('actions.cancel_deletion.modal_heading')}
            description={t('actions.cancel_deletion.modal_description')}
            submit={t('actions.cancel_deletion.modal_submit_label')}
            busy={isBusy}
            onSubmit={() => void keep()}
            onClose={onClose}
        />
    );
}
