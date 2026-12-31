import { Check, ExternalLink, Minus, Table } from 'lucide-react';
import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog as DialogRoot, DialogClose, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { useFrame } from '../../lib/frame';
import { Refused, request } from '../../lib/http';
import { OwnStrings, useStrings, type Strings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { ButtonLink } from '../ButtonLink';
import { CornerClose, Dialog } from '../Dialog';
import { Choice } from '../form/Choice';
import { Required } from '../form/Required';

const INVITE_ASKED = 'open-invite-workspace-members';

type Comparison = { roles: string[]; rows: { label: string; granted: boolean[] }[]; helpUrl: string };
type InviteForm = { text: string; role: string; roles: { value: string; label: string; description: string }[]; compare: Comparison; strings: Strings };

export const openInvite = () => window.dispatchEvent(new CustomEvent(INVITE_ASKED));

export function InviteMembers() {
    const { url, strings } = useFrame();
    const [form, setForm] = useState<InviteForm | null>(null);

    useWindowEvent(INVITE_ASKED, () => void request<InviteForm>(`${url}/invitations/create`).then(setForm, tellFailure));

    return (
        form && (
            <OwnStrings value={{ ...strings, invite: form.strings }}>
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
    const [isComparing, setIsComparing] = useState(false);

    const send = async () => {
        setIsBusy(true);

        try {
            (await request<Toast[]>(url, { method: 'POST', body: { emails, role } })).forEach((notice) => showToast(notice));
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
        <Dialog heading={t('invite.actions.invite_people')} description={form.text} submit={t('invite.actions.send_invitations')} width="lg" busy={isBusy} onSubmit={() => void send()} onClose={onClose}>
            <Field data-invalid={errors.emails ? true : undefined}>
                <FieldLabel htmlFor={id}>
                    <Required>{t('invite.form.emails.label')}</Required>
                </FieldLabel>
                <Textarea
                    id={id}
                    rows={3}
                    required
                    value={emails}
                    placeholder={t('invite.form.emails.placeholder')}
                    aria-invalid={errors.emails ? true : undefined}
                    aria-describedby={`${id}-note`}
                    className="max-sm:text-base"
                    onChange={(event) => setEmails(event.target.value)}
                />
                {errors.emails ? <FieldError id={`${id}-note`}>{errors.emails}</FieldError> : <FieldDescription id={`${id}-note`}>{t('invite.form.emails.helper')}</FieldDescription>}
            </Field>
            <Choice
                label={t('invite.form.invite_as.label')}
                value={role}
                required
                error={errors.role}
                note={form.roles.find(({ value }) => value === role)?.description}
                choices={form.roles.map(({ value, label }) => ({ value, label }))}
                hint={
                    <Button variant="link" className="h-5 px-0 max-sm:-my-3 max-sm:h-11" onClick={() => setIsComparing(true)}>
                        <Table />
                        {t('invite.actions.compare_roles')}
                    </Button>
                }
                onChange={setRole}
            />
            {isComparing && <CompareRoles compare={form.compare} onClose={() => setIsComparing(false)} />}
        </Dialog>
    );
}

function CompareRoles({ compare: { roles, rows, helpUrl }, onClose }: { compare: Comparison; onClose: () => void }) {
    const t = useStrings();
    const cell = 'px-0.5 py-2 text-center sm:px-3';
    const first = 'px-1 py-2 text-left sm:px-3';

    return (
        <DialogRoot open onOpenChange={(open) => !open && onClose()}>
            <DialogContent showCloseButton={false} className="max-h-[calc(100dvh-2rem)] grid-rows-[auto_minmax(0,1fr)_auto] sm:max-w-2xl">
                <DialogHeader className="pr-8">
                    <DialogTitle>{t('invite.actions.compare_roles')}</DialogTitle>
                    <CornerClose />
                </DialogHeader>
                <div tabIndex={0} role="region" aria-label={t('invite.actions.compare_roles')} className="overflow-auto outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <table className="w-full text-xs sm:text-sm">
                        <thead>
                            <tr className="border-b">
                                <th scope="col" className={first}>
                                    <span className="sr-only">{t('invite.role_matrix.capability_column')}</span>
                                </th>
                                {roles.map((role) => (
                                    <th key={role} scope="col" className={`${cell} font-medium text-gray-700 dark:text-gray-200`}>
                                        {role}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map(({ label, granted }) => (
                                <tr key={label} className="border-b border-gray-100 dark:border-white/5">
                                    <th scope="row" className={`${first} font-normal text-gray-700 dark:text-gray-200`}>
                                        {label}
                                    </th>
                                    {granted.map((isGranted, index) => (
                                        <td key={roles[index]} className={cell}>
                                            {isGranted ? <Check className="mx-auto size-4 text-success-600 dark:text-success-400" /> : <Minus className="mx-auto size-4 text-gray-300 dark:text-gray-600" />}
                                            <span className="sr-only">{t(isGranted ? 'invite.role_matrix.granted' : 'invite.role_matrix.not_granted')}</span>
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <DialogFooter className="sm:justify-between">
                    <ButtonLink variant="link" href={helpUrl} target="_blank" rel="noopener" className="px-0 max-sm:h-11 max-sm:text-base">
                        {t('invite.actions.compare_roles_help_link')}
                        <ExternalLink />
                        <span className="sr-only">{t('invite.role_matrix.opens_in_new_tab')}</span>
                    </ButtonLink>
                    <DialogClose render={<Button variant="outline" className="max-sm:h-11 max-sm:text-base" />}>{t('ui.close')}</DialogClose>
                </DialogFooter>
            </DialogContent>
        </DialogRoot>
    );
}
