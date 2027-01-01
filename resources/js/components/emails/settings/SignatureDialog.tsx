import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useStrings, type Strings } from '../../../lib/strings';
import { EmailStrings } from '../../composer/EmailStrings';
import { NO_SIGNATURE, signatureBody, SignatureFields } from '../../composer/SignatureFields';
import { Dialog } from '../../Dialog';
import { Choice } from '../../form/Choice';
import type { Signature } from './types';
import { useSave } from './useSave';

export type MailboxChoice = { value: string; label: string };
type Props = { heading: string; signature: Signature | null; mailbox: string | MailboxChoice[]; only: string[]; onClose: () => void };

// Writes a new signature, or changes one. A saved signature stays with its mailbox.
export default function SignatureDialog({ heading, signature, mailbox, only, onClose }: Props) {
    const t = useStrings();
    const { form } = usePage<{ strings: { form: Strings } }>().props.strings;
    const [chosen, setChosen] = useState(typeof mailbox === 'string' ? mailbox : (mailbox[0]?.value ?? null));
    const [values, setValues] = useState(signature ? { name: signature.name, text: signature.html, isDefault: signature.isDefault } : NO_SIGNATURE);
    const { busy, errors, submit } = useSave(only, ['mailbox', 'name', 'content_html']);

    const save = async () => {
        const isSaved = signature
            ? await submit(`signatures/${signature.id}`, { method: 'PUT', body: signatureBody(values) })
            : await submit('signatures', { method: 'POST', body: { mailbox: chosen, ...signatureBody(values) } });

        if (isSaved) {
            onClose();
        }
    };

    return (
        <Dialog heading={heading} submit={t('ui.submit')} width="2xl" busy={busy} onSubmit={() => void save()} onClose={onClose}>
            {!signature && typeof mailbox !== 'string' && <Choice label={t('signature.fields.connected_account')} value={chosen} error={errors.mailbox} required choices={mailbox} onChange={setChosen} />}
            <EmailStrings client={{ form }}>
                <SignatureFields
                    signature={values}
                    labels={{ name: t('signature.fields.name'), text: t('signature.fields.content'), isDefault: t('signature.fields.is_default') }}
                    errors={errors}
                    onChange={(changed) => setValues((current) => ({ ...current, ...changed }))}
                />
            </EmailStrings>
        </Dialog>
    );
}
