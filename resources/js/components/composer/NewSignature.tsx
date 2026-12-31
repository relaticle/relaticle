import { useState } from 'react';
import type { EmailState, OpenEmail } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { Dialog } from '../Dialog';
import { useCreate } from './create';
import { NO_SIGNATURE, signatureBody, SignatureFields } from './SignatureFields';

type Props = { state: EmailState; email: OpenEmail; onClose: () => void };

// Belongs to the mailbox the email is sent from, and goes under the email at once.
export function NewSignature({ state, email: { draft }, onClose }: Props) {
    const t = useStrings();
    const [signature, setSignature] = useState(NO_SIGNATURE);
    const { errors, busy, save } = useCreate(state.create, 'signatures', onClose);

    return (
        <Dialog
            heading={t('composer.actions.create_signature')}
            submit={t('ui.submit')}
            width="2xl"
            busy={busy}
            onSubmit={() => void save({ mailbox: draft.accountId, ...signatureBody(signature) })}
            onClose={onClose}
        >
            <SignatureFields
                signature={signature}
                labels={{ name: t('composer.fields.signature_name'), text: t('composer.fields.signature_content'), isDefault: t('composer.fields.signature_default') }}
                errors={errors}
                onChange={(changed) => setSignature((current) => ({ ...current, ...changed }))}
            />
        </Dialog>
    );
}
