import { Info } from 'lucide-react';
import { useId, useState } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useStrings } from '../../../lib/strings';
import { Dialog, TextField } from '../../Dialog';
import { controlSize } from '../../form/Picker';
import { SectionForm } from '../../settings/Section';
import { LevelCards } from '../LevelCards';
import { Explained } from './Explained';
import { Part } from './Part';
import type { MailboxPage, MailboxSettings } from './types';
import { useSave } from './useSave';

type Props = Pick<MailboxPage, 'mailbox' | 'settings' | 'levels' | 'confirmation'>;

export function MailboxGeneral({ mailbox, settings, levels, confirmation }: Props) {
    const t = useStrings();
    const [values, setValues] = useState(settings);
    const { busy, errors, setErrors, submit } = useSave(['settings', 'mailbox'], ['sharing_tier', 'hourly_send_limit', 'daily_send_limit', 'is_confirmed', 'phrase']);
    const change = (changed: Partial<MailboxSettings>) => setValues((current) => ({ ...current, ...changed }));
    const save = (answer: { is_confirmed?: true; phrase?: string } = {}) => void submit(`mailboxes/${mailbox.id}`, { method: 'PUT', body: { ...values, ...answer } });

    return (
        <>
            <SectionForm submit={t('mailbox.actions.save')} isBusy={busy} isAside onSubmit={() => save()}>
                <Part heading={t('mailbox.sharing.label')} description={t('mailbox.sharing.hint')}>
                    <LevelCards label={t('mailbox.sharing.label')} levels={levels} value={values.sharing_tier} error={errors.sharing_tier} onChange={(level) => change({ sharing_tier: level })} />
                </Part>
                <Part heading={t('mailbox.general.sync_heading')}>
                    <div className="flex flex-col gap-5 pt-1">
                        <Toggle name="sync_inbox" checked={values.sync_inbox} onChange={(isOn) => change({ sync_inbox: isOn })} />
                        <Toggle name="sync_sent" checked={values.sync_sent} onChange={(isOn) => change({ sync_sent: isOn })} />
                        <div className="grid gap-x-4 gap-y-5 lg:grid-cols-2">
                            <Limit name="hourly_send_limit" value={values.hourly_send_limit} placeholder={t('limits.hourly')} error={errors.hourly_send_limit} onChange={(limit) => change({ hourly_send_limit: limit })} />
                            <Limit name="daily_send_limit" value={values.daily_send_limit} placeholder={t('limits.daily')} error={errors.daily_send_limit} onChange={(limit) => change({ daily_send_limit: limit })} />
                        </div>
                    </div>
                </Part>
            </SectionForm>
            {(errors.is_confirmed ?? errors.phrase) && (
                <Confirmation confirmation={confirmation} level={values.sharing_tier} busy={busy} error={errors.phrase} onConfirm={(phrase) => save({ is_confirmed: true, phrase })} onClose={() => setErrors({})} />
            )}
        </>
    );
}

type ConfirmationProps = { confirmation: MailboxPage['confirmation']; level: string; busy: boolean; error?: string; onConfirm: (phrase: string) => void; onClose: () => void };

// The server asks for this when others would see more or less of the emails that are here already.
function Confirmation({ confirmation: { heading, phrase, label, levels }, level, busy, error, onConfirm, onClose }: ConfirmationProps) {
    const t = useStrings();
    const [typed, setTyped] = useState('');
    const { description, asksForPhrase } = levels[level]!;

    return (
        <Dialog heading={heading} description={description} submit={t('ui.confirm')} busy={busy} onSubmit={() => onConfirm(typed)} onClose={onClose}>
            {asksForPhrase && <TextField label={label} value={typed} placeholder={phrase} error={error} required onChange={setTyped} />}
        </Dialog>
    );
}

// The words of these fields are the same in all their places, and `name` says which ones.
const useField = (name: string) => {
    const t = useStrings();

    return { label: t(`mailboxes.settings.${name}.label`), hint: t(`mailboxes.settings.${name}.helper_text`) };
};

const Why = ({ label, hint }: { label: string; hint: string }) => (
    <Explained
        title={label}
        text={hint}
        trigger={<button type="button" className="touch-target relative rounded-full text-gray-400 outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:after:absolute max-sm:after:-inset-3.5 dark:text-gray-500" />}
    >
        <Info className="size-4" />
    </Explained>
);

function Toggle({ name, checked, onChange }: { name: string; checked: boolean; onChange: (isOn: boolean) => void }) {
    const id = useId();
    const { label, hint } = useField(name);

    return (
        <div className="grid items-center gap-x-4 gap-y-2 sm:grid-cols-3">
            <span className="flex items-center gap-1.5">
                <FieldLabel htmlFor={id}>{label}</FieldLabel>
                <Why label={label} hint={hint} />
            </span>
            <Switch id={id} checked={checked} onCheckedChange={onChange} />
        </div>
    );
}

function Limit({ name, value, placeholder, error, onChange }: { name: string; value: string; placeholder: string; error?: string; onChange: (limit: string) => void }) {
    const id = useId();
    const { label, hint } = useField(name);

    return (
        <Field data-invalid={error ? true : undefined}>
            <span className="flex items-center gap-1.5">
                <FieldLabel htmlFor={id}>{label}</FieldLabel>
                <Why label={label} hint={hint} />
            </span>
            <Input id={id} type="number" min={1} step={1} inputMode="numeric" value={value} placeholder={placeholder} aria-invalid={error ? true : undefined} aria-describedby={error && `${id}-error`} className={controlSize} onChange={(event) => onChange(event.target.value)} />
            {error && <FieldError id={`${id}-error`}>{error}</FieldError>}
        </Field>
    );
}
