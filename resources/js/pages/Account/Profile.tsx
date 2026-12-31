import { usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { TextField } from '../../components/Dialog';
import { PhotoField } from '../../components/form/PhotoField';
import { Picker } from '../../components/form/Picker';
import { Questions } from '../../components/Questions';
import { IdentityDialog, useChange, useIdentity } from '../../components/settings/IdentityDialog';
import { Section, SectionButton, SectionForm } from '../../components/settings/Section';
import { accountLayout, AccountPage } from '../../components/settings/SettingsPage';
import { ask } from '../../lib/ask';
import { useFrame } from '../../lib/frame';
import type { Photo } from '../../lib/photo';
import { useStrings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { send } from '../../lib/send';

type Profile = { name: string; email: string; timezone: string | null; locale: string | null; photo: string | null };
type EmailChange = { email: string; text: string; isNewLanguage: boolean };
type Props = { profile: Profile; photoTypes: string[]; timezones: Record<string, string>; locales: Record<string, string>; graceDays: number | null };

export default function ProfilePage() {
    const t = useStrings();
    const { graceDays } = usePage<Props>().props;

    return (
        <AccountPage title={t('title')}>
            <Information />
            {graceDays !== null && <DeleteAccount days={graceDays} />}
            <Questions />
        </AccountPage>
    );
}

ProfilePage.layout = accountLayout;

function Information() {
    const t = useStrings();
    const { url } = useFrame();
    const { profile, photoTypes, timezones, locales } = usePage<Props>().props;
    const { proven } = useIdentity();
    // Back from Google or Microsoft with the proof for a new address.
    const [values, setValues] = useState(() => (proven?.change === 'change_email' && proven.target ? { ...profile, email: proven.target } : profile));
    const [photo, setPhoto] = useState<Photo | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const [emailChange, setEmailChange] = useState<EmailChange | null>(null);
    const enter = (field: keyof Profile) => (value: string | null) => setValues((current) => ({ ...current, [field]: value }));
    const { name, email, timezone, locale } = values;

    const save = async () => {
        setIsBusy(true);
        setErrors({});

        try {
            // PHP reads files only from a POST.
            const flash = await send('post', `${url}/account/profile`, { _method: 'put', name, email, timezone, locale, photo: photo?.file ?? null }, 'updateProfileInformation');

            setPhoto(null);
            setEmailChange((flash.emailChange as EmailChange | undefined) ?? null);
        } catch (failure) {
            setErrors(fieldErrors(failure, ['name', 'email', 'timezone', 'locale', 'photo', 'profile_photo_path']));
        }

        setIsBusy(false);
    };

    const removePhoto = () =>
        ask({ title: t('actions.remove_photo'), submit: t('sections.mfa.confirm'), tone: 'danger', run: () => send('delete', `${url}/account/photo`) });

    const leaveEmailChange = () => {
        setEmailChange(null);

        // Only a new document speaks the new language.
        if (emailChange?.isNewLanguage) {
            window.location.reload();
        }
    };

    return (
        <Section heading={t('sections.update_profile_information.title')} description={t('sections.update_profile_information.description')}>
            <SectionForm submit={t('actions.save')} isBusy={isBusy} onSubmit={() => void save()}>
                <PhotoField label={t('form.profile_photo.label')} saved={profile.photo} photo={photo} types={photoTypes} error={errors.photo ?? errors.profile_photo_path} onPick={setPhoto} />
                {profile.photo && (
                    <SectionButton isDanger isSmall onClick={removePhoto}>
                        {t('actions.remove_photo')}
                    </SectionButton>
                )}
                <TextField label={t('form.name.label')} value={name} error={errors.name} autoComplete="name" required onChange={enter('name')} />
                <TextField label={t('form.email.label')} type="email" value={email} error={errors.email} autoComplete="email" required onChange={enter('email')} />
                <Select label={t('form.timezone.label')} hint={t('form.timezone.helper_text')} placeholder={t('form.timezone.placeholder')} options={timezones} value={timezone} error={errors.timezone} onChange={enter('timezone')} />
                <Select label={t('form.locale.label')} hint={t('form.locale.helper_text')} placeholder={t('form.locale.placeholder')} options={locales} value={locale} error={errors.locale} onChange={enter('locale')} />
            </SectionForm>
            {emailChange && (
                <IdentityDialog
                    change="change_email"
                    target={emailChange.email}
                    heading={t('confirm.heading')}
                    description={emailChange.text}
                    submit={t('sections.mfa.confirm')}
                    run={() => send('post', `${url}/account/email`, { email: emailChange.email })}
                    onClose={leaveEmailChange}
                />
            )}
        </Section>
    );
}

type SelectProps = { label: string; hint: string; placeholder: string; options: Record<string, string>; value: string | null; error?: string; onChange: (value: string | null) => void };

function Select({ label, hint, placeholder, options, value, error, onChange }: SelectProps) {
    const t = useStrings();
    const id = useId();
    const entries = Object.entries(options).map(([option, text]) => ({ id: option, label: text }));

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel id={`${id}-label`} htmlFor={id}>
                {label}
            </FieldLabel>
            <Picker
                id={id}
                label={label}
                options={entries}
                chosen={entries.filter((option) => option.id === value)}
                placeholder={placeholder}
                searchLabel={t('form.search')}
                invalid={error !== undefined}
                describedBy={`${id}-note`}
                onChange={([chosen]) => onChange(chosen?.id ?? null)}
            />
            {error ? <FieldError id={`${id}-note`}>{error}</FieldError> : <FieldDescription id={`${id}-note`}>{hint}</FieldDescription>}
        </Field>
    );
}

function DeleteAccount({ days }: { days: number }) {
    const t = useStrings();
    const { url } = useFrame();
    const { email } = usePage<Props>().props.profile;
    const [change, setChange] = useChange('delete_account');
    const [typed, setTyped] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});

    return (
        <Section heading={t('sections.delete_account.title')} description={t('sections.delete_account.description', { days })}>
            <div className="flex flex-col gap-6">
                <p className="text-sm/5">{t('sections.delete_account.notice', { days })}</p>
                <SectionButton isDanger isSmall onClick={() => setChange({ change: 'delete_account', target: null })}>
                    {t('actions.delete_account')}
                </SectionButton>
            </div>
            {change && (
                <IdentityDialog
                    {...change}
                    heading={t('sections.delete_account.title')}
                    description={t('modals.delete_account.notice', { days })}
                    submit={t('actions.delete_account')}
                    tone="danger"
                    fields={['confirm_email']}
                    run={() => send('delete', `${url}/account`, { confirm_email: typed })}
                    onErrors={setErrors}
                    onClose={() => {
                        setChange(null);
                        setTyped('');
                        setErrors({});
                    }}
                >
                    <TextField label={t('sections.delete_account.confirm_email_label')} value={typed} error={errors.confirm_email} placeholder={email} autoComplete="off" required onChange={setTyped} />
                </IdentityDialog>
            )}
        </Section>
    );
}
