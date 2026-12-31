import { CircleX } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { AccountPage } from '../../components/auth/AccountPage';
import { Challenge, type Challenger } from '../../components/auth/Challenge';
import { DeveloperAccounts, type Developers } from '../../components/auth/DeveloperAccounts';
import { Honeypot, type Trap } from '../../components/auth/Honeypot';
import { ProviderButtons, type Provider } from '../../components/auth/ProviderButtons';
import { TextLink } from '../../components/auth/TextLink';
import { FormField } from '../../components/standalone/FormField';
import { Sentence } from '../../components/standalone/Sentence';
import { paperLook, WideButton } from '../../components/standalone/WideButton';
import { track } from '../../lib/analytics';
import { Refused, request } from '../../lib/http';
import { usePasskeySignIn, type PasskeySettings } from '../../lib/passkey-sign-in';
import { useRefusedField } from '../../lib/refused-field';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';

type Method = { step: 'password' | 'signup' | 'passkey' | 'social'; hasPassword: boolean; provider: string | null };
type Answer = { method: Method | null; problem: string | null; refusal: string | null; notice: Toast | null; url: string | null };

type Props = {
    error: string | null;
    canResetLinkedAccount: boolean;
    invitedTo: { text: string; workspace: string } | null;
    email: string;
    providers: Provider[];
    passkeys: PasskeySettings;
    honeypot: Trap;
    challenge: { key: string; blocked: string } | null;
    developers: Developers | null;
    urls: { method: string; signIn: string; signUp: string; reset: string };
};

// What analytics counts a refused field as.
const REFUSED_FIELDS: Record<string, string> = { email: 'email', password: 'password', cf_turnstile_response: 'challenge' };

export default function SignIn({ error, canResetLinkedAccount, invitedTo, email: knownEmail, providers, passkeys, honeypot, challenge, developers, urls }: Props) {
    const t = useStrings();
    const [email, setEmail] = useState(knownEmail);
    const [answeredEmail, setAnsweredEmail] = useState('');
    const [method, setMethod] = useState<Method | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const passkey = usePasskeySignIn(passkeys, t('login.unsupported'));
    const challenger = useRef<Challenger>(null);
    const form = useRefusedField(errors);
    const step = method?.step;
    const isSignup = step === 'signup';
    const hasPasswordField = step === 'password' || isSignup;

    const ask = async (url: string, fields: Record<string, unknown>) => {
        const { method: next, problem, refusal, notice, url: destination } = await request<Answer>(url, { method: 'POST', body: fields });

        if (destination) {
            window.location.assign(destination);

            return true;
        }

        if (refusal) {
            track(`signup_refused_${refusal}`);
        }

        if (notice) {
            showToast(notice);

            return false;
        }

        setMethod(next);
        setAnsweredEmail(email);
        setErrors(problem ? { email: problem } : {});

        if (next?.step === 'signup') {
            track('signup_started');
        } else if (next?.step === 'passkey') {
            passkey.verify();
        }

        return false;
    };

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        // Enter submits before the field is left, so the address may be another one by now.
        const step = email === answeredEmail ? method?.step : undefined;

        if (isBusy || step === 'social') {
            return;
        }

        if (step === 'passkey') {
            passkey.verify();

            return;
        }

        const { password, ...fields } = Object.fromEntries(new FormData(event.currentTarget));
        const isSignup = step === 'signup';
        let isLeaving = false;

        setIsBusy(true);

        try {
            if (isSignup && challenge) {
                const token = await challenger.current?.pass();

                if (!token) {
                    setIsBusy(false);

                    return;
                }

                fields.cf_turnstile_response = token;
            }

            isLeaving = await (step ? ask(isSignup ? urls.signUp : urls.signIn, { ...fields, password }) : ask(urls.method, fields));
        } catch (failure) {
            if (failure instanceof Refused) {
                setErrors(failure.errors);

                if (isSignup) {
                    Object.keys(failure.errors).forEach((field) => track(`signup_refused_${REFUSED_FIELDS[field]}`));
                }
            } else {
                tellFailure();
            }
        }

        // The button waits for the next page, so nobody signs up twice.
        if (!isLeaving) {
            challenger.current?.renew();
            setIsBusy(false);
        }
    };

    // Another address signs in another way.
    const leaveEmail = () => {
        if (method && email !== answeredEmail) {
            setMethod(null);
            setErrors({});
        }
    };

    return (
        <AccountPage title={t('title')} heading={t('login.welcome')}>
            {invitedTo && (
                <p className="text-center text-sm text-gray-500 dark:text-gray-400">
                    <Sentence text={invitedTo.text} place="<strong>:workspace</strong>">
                        <strong>{invitedTo.workspace}</strong>
                    </Sentence>
                </p>
            )}
            <div className="mt-6 flex flex-col gap-6">
                {error && (
                    <div role="alert" className="flex gap-3 rounded-xl bg-danger-50 p-4 ring-1 ring-danger-600/20 dark:bg-[color-mix(in_oklab,var(--color-gray-900)_90%,var(--color-danger-400))] dark:ring-danger-400/30">
                        <CircleX className="size-6 shrink-0 text-danger-400" />
                        <div className="flex min-w-0 flex-col gap-1 text-sm">
                            <p className="font-medium text-gray-950 dark:text-white">{t('failed')}</p>
                            <p className="text-gray-600 dark:text-gray-400">{error}</p>
                            {canResetLinkedAccount && (
                                <TextLink href={urls.reset} className="mt-2 self-start">
                                    {t('login.social_reset')}
                                </TextLink>
                            )}
                        </div>
                    </div>
                )}
                {(providers.length > 0 || step === 'passkey') && (
                    <div className="flex flex-col">
                        {providers.length > 0 && (
                            <>
                                <ProviderButtons providers={providers} />
                                <div className="mt-6 flex items-center">
                                    <span className="h-px flex-1 bg-gray-300 dark:bg-gray-700" />
                                    <span className="mx-2 text-sm text-gray-500 dark:text-gray-400">{t('or')}</span>
                                    <span className="h-px flex-1 bg-gray-300 dark:bg-gray-700" />
                                </div>
                            </>
                        )}
                        {step === 'passkey' && (
                            <div aria-live="polite" className="mt-4 flex flex-col items-center gap-2 text-center text-sm">
                                {passkey.isWaiting && <p className="text-gray-500 dark:text-gray-400">{t('login.passkey_waiting')}</p>}
                                {passkey.error && <p className="text-danger-600 dark:text-danger-400">{passkey.error}</p>}
                                {!passkey.isWaiting && (
                                    <Button variant="outline" className={`${paperLook} px-3 max-sm:h-11`} onClick={passkey.verify}>
                                        {t('login.passkey_retry')}
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                )}
                <form ref={form} method="post" className="flex flex-col gap-6" onSubmit={(event) => void submit(event)}>
                    <Honeypot trap={honeypot} />
                    <FormField
                        name="email"
                        type="email"
                        label={t('email')}
                        isLabelHidden
                        placeholder={t('login.email_placeholder')}
                        autoComplete="username webauthn"
                        autoFocus
                        required
                        maxLength={255}
                        value={email}
                        error={errors.email}
                        onChange={(event) => setEmail(event.target.value)}
                        onBlur={leaveEmail}
                    />
                    {hasPasswordField && (
                        <FormField
                            key={step}
                            name="password"
                            type="password"
                            label={t('password')}
                            isLabelHidden
                            placeholder={t('login.password_placeholder')}
                            above={
                                step === 'password' && (
                                    <TextLink href={urls.reset} className="self-start">
                                        {t('forgot')}
                                    </TextLink>
                                )
                            }
                            below={isSignup ? t('login.password_helper') : undefined}
                            autoComplete={isSignup ? 'new-password' : 'current-password'}
                            autoFocus
                            required
                            error={errors.password}
                        />
                    )}
                    {isSignup && challenge && <Challenge ref={challenger} siteKey={challenge.key} blocked={challenge.blocked} error={errors.cf_turnstile_response} />}
                    <WideButton type="submit" busy={isBusy}>
                        {step === 'password' ? t('sign_in') : isSignup ? t('login.sign_up') : t('login.continue')}
                    </WideButton>
                </form>
                {step === 'passkey' && method?.hasPassword && (
                    <p className="mt-3 text-center text-sm">
                        <button type="button" className="touch-target relative text-primary-600 underline-offset-2 hover:underline max-sm:min-h-11 max-sm:px-4 dark:text-primary-300" onClick={() => setMethod({ ...method, step: 'password' })}>
                            {t('login.use_password')}
                        </button>
                    </p>
                )}
                {step === 'social' && (
                    <div role="status" className="mt-3 flex flex-col gap-2 text-center text-sm text-gray-500 dark:text-gray-400">
                        <p>{t('login.social_hint', { provider: method?.provider ?? '' })}</p>
                        <p>
                            {t('login.social_reset_question', { provider: method?.provider ?? '' })} <TextLink href={urls.reset}>{t('login.social_reset')}</TextLink>
                        </p>
                    </div>
                )}
                {developers && <DeveloperAccounts developers={developers} />}
            </div>
        </AccountPage>
    );
}
