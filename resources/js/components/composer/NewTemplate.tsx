import { useState } from 'react';
import { withSignature, type EmailState, type OpenEmail } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { Dialog, TextField } from '../Dialog';
import { useCreate } from './create';
import { SwitchField, TextBox } from './FormParts';

type Props = { state: EmailState; email: OpenEmail; onClose: () => void };

// Starts with the email as it is written, without its signature: every use of the template adds the one of that moment.
export function NewTemplate({ state, email: { draft, client }, onClose }: Props) {
    const t = useStrings();
    const [name, setName] = useState(draft.subject ?? '');
    const [subject, setSubject] = useState(draft.subject ?? '');
    const [text, setText] = useState(() => withSignature(draft.bodyHtml, null));
    const [isShared, setIsShared] = useState(false);
    const { errors, busy, save } = useCreate(state.create, 'templates', onClose);
    const field = (key: string) => t(`composer.template_form.${key}`);

    return (
        <Dialog heading={t('composer.actions.create_template')} submit={t('ui.submit')} width="2xl" busy={busy} onSubmit={() => void save({ name, subject, body_html: text, is_shared: isShared })} onClose={onClose}>
            <TextField label={field('name.label')} value={name} error={errors.name} maxLength={100} required onChange={setName} />
            <TextField label={field('subject.label')} value={subject} error={errors.subject} required onChange={setSubject} />
            <TextBox label={field('body_html.label')} value={text} variables={client.variables} error={errors.body_html} onChange={setText} />
            <SwitchField label={field('is_shared.label')} hint={field('is_shared.helper_text')} checked={isShared} onChange={setIsShared} />
        </Dialog>
    );
}
