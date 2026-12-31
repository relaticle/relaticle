import { ArrowLeft, Send } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AccountPage } from '../../components/auth/AccountPage';
import { IconDisc } from '../../components/auth/IconDisc';
import { TextLink } from '../../components/auth/TextLink';
import { FormField } from '../../components/standalone/FormField';
import { WideButton } from '../../components/standalone/WideButton';
import { Refused, request } from '../../lib/http';
import { useRefusedField } from '../../lib/refused-field';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';

type Props = { email: string; urls: { signIn: string; send: string } };

export default function RequestReset({ email: knownEmail, urls }: Props) {
    const t = useStrings();
    const [email, setEmail] = useState(knownEmail);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sent, setSent] = useState<string | null>(null);
    const [isBusy, setIsBusy] = useState(false);
    const form = useRefusedField(errors);

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        if (isBusy) {
            return;
        }

        setIsBusy(true);

        try {
            const { notice, sent: text } = await request<{ notice: Toast; sent?: string }>(urls.send, { method: 'POST', body: { email } });

            setErrors({});

            if (text) {
                setSent(text);
                setEmail('');
            }

            // On a phone the page itself says where the link went, and a toast would cover it.
            if (!text || !isPhone()) {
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
        <AccountPage
            title={t('title')}
            heading={t('heading')}
            below={
                <TextLink href={urls.signIn}>
                    <ArrowLeft className="size-4" />
                    {t('actions.login.label')}
                </TextLink>
            }
        >
            {sent && (
                <div role="status" className="flex flex-col items-center text-center lg:hidden">
                    <IconDisc>
                        <Send />
                    </IconDisc>
                    <h2 className="mt-4 text-lg font-semibold text-gray-950 dark:text-white">{t('check_inbox')}</h2>
                    <p className="mt-1 w-full text-sm wrap-break-word text-gray-600 dark:text-gray-300">{sent}</p>
                    <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">{t('spam_hint')}</p>
                </div>
            )}
            <form ref={form} method="post" className="flex flex-col gap-6" onSubmit={(event) => void submit(event)}>
                <FormField
                    name="email"
                    type="email"
                    label={t('form.email.label')}
                    isLabelHidden
                    placeholder={t('placeholder')}
                    autoComplete="email"
                    autoFocus
                    required
                    maxLength={255}
                    value={email}
                    error={errors.email}
                    onChange={(event) => setEmail(event.target.value)}
                />
                <WideButton type="submit" busy={isBusy}>
                    {t('form.actions.request.label')}
                </WideButton>
            </form>
        </AccountPage>
    );
}
