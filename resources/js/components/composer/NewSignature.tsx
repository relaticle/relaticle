import { useState } from 'react';
import type { EmailState, OpenEmail } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { Dialog, TextField } from '../Dialog';
import { useCreate } from './create';
import { SwitchField, TextBox } from './FormParts';

type Props = { state: EmailState; email: OpenEmail; onClose: () => void };

// Belongs to the mailbox the email is sent from, and goes under the email at once.
export function NewSignature({ state, email: { draft }, onClose }: Props) {
    const t = useStrings();
    const [name, setName] = useState('');
    const [text, setText] = useState('');
    const [isDefault, setIsDefault] = useState(false);
    const { errors, busy, save } = useCreate(state.create, 'signatures', onClose);

    return (
        <Dialog
            heading={t('composer.actions.create_signature')}
            submit={t('ui.submit')}
            width="2xl"
            busy={busy}
            onSubmit={() => void save({ mailbox: draft.accountId, name, content_html: text, is_default: isDefault })}
            onClose={onClose}
        >
            <TextField label={t('composer.fields.signature_name')} value={name} error={errors.name} maxLength={100} required onChange={setName} />
            <TextBox label={t('composer.fields.signature_content')} value={text} error={errors.content_html} isPlain onChange={setText} />
            <SwitchField label={t('composer.fields.signature_default')} checked={isDefault} onChange={setIsDefault} />
        </Dialog>
    );
}
