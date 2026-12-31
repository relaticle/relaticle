import { useState, type FormEvent } from 'react';
import { AccountPage } from '../../components/auth/AccountPage';
import { FormField } from '../../components/standalone/FormField';
import { WideButton } from '../../components/standalone/WideButton';
import { Refused, request } from '../../lib/http';
import { useRefusedField } from '../../lib/refused-field';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';

export default function ResetPassword({ email, url }: { email: string; url: string }) {
    const t = useStrings();
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const form = useRefusedField(errors);

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (isBusy) {
            return;
        }

        const { password, password_confirmation } = Object.fromEntries(new FormData(event.currentTarget));

        setIsBusy(true);

        try {
            const { notice, url: next } = await request<{ notice?: Toast; url?: string }>(url, { method: 'POST', body: { password, password_confirmation } });

            if (next) {
                window.location.assign(next);

                return;
            }

            setErrors({});

            if (notice) {
                showToast(notice);
            }
        } catch (failure) {
            if (failure instanceof Refused) {
                setErrors(failure.errors);
            } else {
                tellFailure();
            }
        }

        setIsBusy(false);
    };

    return (
        <AccountPage title={t('title')} heading={t('heading')}>
            <form ref={form} method="post" className="flex flex-col gap-6" onSubmit={(event) => void submit(event)}>
                {/* Read by password managers, so it is no plain text. */}
                <FormField name="email" type="email" label={t('form.email.label')} autoComplete="username" value={email} readOnly disabled />
                <FormField name="password" type="password" label={t('form.password.label')} below={t('helper')} autoComplete="new-password" required error={errors.password} />
                <FormField name="password_confirmation" type="password" label={t('form.password_confirmation.label')} autoComplete="new-password" required error={errors.password_confirmation} />
                <WideButton type="submit" busy={isBusy}>
                    {t('form.actions.reset.label')}
                </WideButton>
            </form>
        </AccountPage>
    );
}
