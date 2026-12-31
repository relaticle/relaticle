import { useState, type FormEvent } from 'react';
import { useRefusedField } from '../../lib/refused-field';
import { useSetupAnswer } from '../../lib/setup-answer';
import { useStrings } from '../../lib/strings';
import { Choice } from '../form/Choice';
import { FormField } from '../standalone/FormField';
import { WideButton } from '../standalone/WideButton';
import { StepActions, StepHeading } from './OnboardingPage';

export type InviteQuestion = { role: string; roles: { value: string; label: string }[] };

export function InviteStep({ question: { role: firstRole, roles }, url }: { question: InviteQuestion; url: string }) {
    const t = useStrings();
    const { send, errors, isBusy } = useSetupAnswer(['emails', 'role']);
    const [emails, setEmails] = useState('');
    const [role, setRole] = useState(firstRole);
    const form = useRefusedField(errors);

    const finish = (event: FormEvent) => {
        event.preventDefault();
        void send(url, 'POST', { emails, role });
    };

    return (
        <form ref={form} noValidate className="flex flex-1 flex-col" onSubmit={finish}>
            <StepHeading title={t('invite.heading')} description={t('invite.description')} />
            <div className="mt-6 flex gap-3 max-sm:flex-col">
                <FormField name="emails" label={t('invite.emails_label')} placeholder={t('invite.emails_placeholder')} autoCapitalize="none" spellCheck={false} value={emails} error={errors.emails} onChange={(event) => setEmails(event.target.value)} />
                <div className="shrink-0">
                    <Choice label={t('invite_as')} value={role} error={errors.role} choices={roles} onChange={setRole} />
                </div>
            </div>
            <p className="mt-2 text-sm text-pretty text-gray-600 dark:text-gray-400">{t('invite.helper')}</p>
            <StepActions>
                <WideButton type="submit" busy={isBusy} className="h-10">
                    {t(emails.trim() === '' ? 'create.actions.get_started' : 'invite.send_and_start')}
                </WideButton>
            </StepActions>
        </form>
    );
}
