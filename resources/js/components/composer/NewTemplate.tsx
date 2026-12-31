import { useState } from 'react';
import { withSignature, type EmailState, type OpenEmail } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { Dialog } from '../Dialog';
import { useCreate } from './create';
import { templateBody, TemplateFields, type Template } from './TemplateFields';

type Props = { state: EmailState; email: OpenEmail; onClose: () => void };

// Starts with the email as it is written, without its signature: every use of the template adds the one of that moment.
export function NewTemplate({ state, email: { draft, client }, onClose }: Props) {
    const t = useStrings();
    const [template, setTemplate] = useState<Template>(() => ({ name: draft.subject ?? '', subject: draft.subject ?? '', text: withSignature(draft.bodyHtml, null), isShared: false }));
    const { errors, busy, save } = useCreate(state.create, 'templates', onClose);

    return (
        <Dialog heading={t('composer.actions.create_template')} submit={t('ui.submit')} width="2xl" busy={busy} onSubmit={() => void save(templateBody(template))} onClose={onClose}>
            <TemplateFields template={template} variables={client.variables} errors={errors} onChange={(changed) => setTemplate((current) => ({ ...current, ...changed }))} />
        </Dialog>
    );
}
