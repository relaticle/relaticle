import { useId, useState } from 'react';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { useFrame } from '../../lib/frame';
import { Refused, request } from '../../lib/http';
import { OwnStrings, useStrings, type Strings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { CompareRoles, type Comparison } from '../CompareRoles';
import { Dialog } from '../Dialog';
import { Choice } from '../form/Choice';
import { Required } from '../form/Required';

const INVITE_ASKED = 'open-invite-workspace-members';
export const MEMBERS_INVITED = 'workspace-members-invited';

type InviteForm = { text: string; role: string; roles: { value: string; label: string; description: string }[]; compare: Comparison; strings: Strings };

export const openInvite = () => window.dispatchEvent(new CustomEvent(INVITE_ASKED));

export function InviteMembers() {
    const { url, strings } = useFrame();
    const [form, setForm] = useState<InviteForm | null>(null);

    useWindowEvent(INVITE_ASKED, () => void request<InviteForm>(`${url}/invitations/create`).then(setForm, tellFailure));

    return (
        form && (
            <OwnStrings value={{ ...strings, ...form.strings }}>
                <InviteDialog form={form} url={`${url}/invitations`} onClose={() => setForm(null)} />
            </OwnStrings>
        )
    );
}

function InviteDialog({ form, url, onClose }: { form: InviteForm; url: string; onClose: () => void }) {
    const t = useStrings();
    const id = useId();
    const [emails, setEmails] = useState('');
    const [role, setRole] = useState(form.role);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);

    const send = async () => {
        setIsBusy(true);

        try {
            (await request<Toast[]>(url, { method: 'POST', body: { emails, role } })).forEach((notice) => showToast(notice));
            window.dispatchEvent(new CustomEvent(MEMBERS_INVITED));
            onClose();
        } catch (failure) {
            if (failure instanceof Refused) {
                setErrors(failure.errors);
            } else {
                tellFailure();
            }
        } finally {
            setIsBusy(false);
        }
    };

    return (
        <Dialog heading={t('actions.invite_people')} description={form.text} submit={t('actions.send_invitations')} width="lg" busy={isBusy} onSubmit={() => void send()} onClose={onClose}>
            <Field data-invalid={errors.emails ? true : undefined}>
                <FieldLabel htmlFor={id}>
                    <Required>{t('form.emails.label')}</Required>
                </FieldLabel>
                <Textarea
                    id={id}
                    rows={3}
                    required
                    value={emails}
                    placeholder={t('form.emails.placeholder')}
                    aria-invalid={errors.emails ? true : undefined}
                    aria-describedby={`${id}-note`}
                    className="max-sm:text-base"
                    onChange={(event) => setEmails(event.target.value)}
                />
                {errors.emails ? <FieldError id={`${id}-note`}>{errors.emails}</FieldError> : <FieldDescription id={`${id}-note`}>{t('form.emails.helper')}</FieldDescription>}
            </Field>
            <Choice
                label={t('form.invite_as.label')}
                value={role}
                required
                error={errors.role}
                note={form.roles.find(({ value }) => value === role)?.description}
                choices={form.roles.map(({ value, label }) => ({ value, label }))}
                hint={<CompareRoles compare={form.compare} />}
                onChange={setRole}
            />
        </Dialog>
    );
}
