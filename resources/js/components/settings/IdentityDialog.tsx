import { usePage } from '@inertiajs/react';
import { FingerprintPattern } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { useFrame } from '../../lib/frame';
import { Refused, request } from '../../lib/http';
import { confirmWithPasskey, isCancelled, type PasskeyRoutes } from '../../lib/passkeys';
import { useStrings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { Dialog, TextField } from '../Dialog';
import { CodeField } from '../form/CodeField';
import { PasswordField } from '../form/PasswordField';
import { BrandIcon } from './BrandIcon';

export type Change = { change: string; target: string | null };

type Identity = {
    hasPassword: boolean;
    passkey: PasskeyRoutes | null;
    hasMfa: boolean;
    providers: { name: string; label: string; icon: string }[];
    // What needs no more than the proof the member gave a short while ago.
    settled: string[];
    proven: Change | null;
    // What the member was doing before the trip to Google or Microsoft.
    resumed: Change | null;
};

export const useIdentity = () => usePage<{ identity: Identity }>().props.identity;

// The change a dialog asks a proof for. It opens again by itself after the trip to Google or Microsoft.
export function useChange(...changes: string[]) {
    const { resumed } = useIdentity();

    return useState<Change | null>(() => (resumed && changes.includes(resumed.change) ? resumed : null));
}

type Props = Change & {
    heading: string;
    description?: string;
    submit: string;
    tone?: 'danger';
    fields?: string[];
    children?: ReactNode;
    run: () => Promise<unknown>;
    onErrors?: (errors: Record<string, string>) => void;
    onClose: () => void;
};

// Asks who the member is, and then runs the change. The server checks the proof once more when it writes.
export function IdentityDialog({ change, target, heading, description, submit, tone, fields = [], children, run, onErrors, onClose }: Props) {
    const t = useStrings();
    const { url } = useFrame();
    const { hasPassword, passkey, hasMfa, providers, settled, proven } = useIdentity();
    const [isProven, setIsProven] = useState(() => settled.includes(change) || (proven?.change === change && proven.target === target));
    const [usesPassword, setUsesPassword] = useState(passkey === null);
    const [usesRecoveryCode, setUsesRecoveryCode] = useState(false);
    const [proof, setProof] = useState({ password: '', code: '', recovery_code: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const isClosed = useRef(false);
    const asksPassword = !isProven && hasPassword && usesPassword;
    const asksPasskey = !isProven && passkey !== null && !usesPassword;
    const asksProvider = !isProven && providers.length > 0;
    const second = usesRecoveryCode ? 'recovery_code' : 'code';
    const enter = (field: keyof typeof proof) => (value: string) => setProof((current) => ({ ...current, [field]: value }));

    useEffect(() => {
        isClosed.current = false;

        return () => {
            isClosed.current = true;
        };
    }, []);

    const begin = (body: object) => request<{ isProven?: boolean; url?: string }>(`${url}/account/identity`, { method: 'POST', body: { change, target, ...body } });

    const prove = async () => {
        const answer = await begin(asksPassword ? { password: proof.password, ...(hasMfa && { [second]: proof[second] }) } : {});

        if (answer.isProven) {
            return;
        }

        if (passkey === null) {
            throw new Refused({ identity: t('confirm.required') });
        }

        await confirmWithPasskey(passkey).catch((failure) => {
            throw isCancelled(failure) ? failure : new Refused({ identity: t('notifications.identity_confirmation_failed.title') });
        });
    };

    const answer = async () => {
        setIsBusy(true);
        setErrors({});
        onErrors?.({});

        try {
            if (!isProven) {
                await prove();

                // Cancel means no, also while the server checks the proof.
                if (isClosed.current) {
                    return;
                }

                setIsProven(true);
            }

            await run();
            onClose();
        } catch (failure) {
            if (!isCancelled(failure)) {
                refuse(failure);
            }
        }

        setIsBusy(false);
    };

    const refuse = (failure: unknown) => {
        const refused = fieldErrors(failure, ['identity', 'password', 'code', 'recovery_code', ...fields]);

        setErrors(refused);
        onErrors?.(refused);

        if (refused.identity) {
            setIsProven(false);
        }
    };

    const leave = async (provider: string) => {
        setIsBusy(true);

        try {
            window.location.assign((await begin({ provider })).url ?? '');
        } catch (failure) {
            setIsBusy(false);
            refuse(failure);
        }
    };

    const label = isBusy && asksPasskey ? t('sections.passkeys.waiting') : submit;

    return (
        <Dialog
            heading={heading}
            description={description}
            tone={tone}
            busy={isBusy}
            submit={
                asksProvider ? null : (
                    <>
                        {asksPasskey && <FingerprintPattern />}
                        {label}
                    </>
                )
            }
            onSubmit={() => void answer()}
            onClose={onClose}
        >
            {children}
            {asksPasskey && (
                <div className="flex flex-col items-start gap-1">
                    <p>{t('sections.passkeys.method_hint')}</p>
                    {hasPassword && (
                        <TextButton onClick={() => setUsesPassword(true)}>{t('sections.passkeys.use_password')}</TextButton>
                    )}
                </div>
            )}
            {asksPassword && (
                <>
                    <PasswordField label={t('form.password.label')} value={proof.password} error={errors.password} autoComplete="current-password" onChange={enter('password')} />
                    {hasMfa &&
                        (usesRecoveryCode ? (
                            <TextField label={t('code.recovery_code')} value={proof.recovery_code} error={errors.recovery_code} placeholder={t('code.recovery_placeholder')} autoComplete="off" required onChange={enter('recovery_code')} />
                        ) : (
                            <CodeField label={t('code.code')} value={proof.code} error={errors.code} onChange={enter('code')} />
                        ))}
                    {hasMfa && <TextButton onClick={() => setUsesRecoveryCode(!usesRecoveryCode)}>{t(usesRecoveryCode ? 'code.use_code' : 'code.use_recovery_code')}</TextButton>}
                </>
            )}
            {asksProvider && (
                <div className="flex flex-col gap-2">
                    {providers.map(({ name, label: text, icon }) => (
                        <Button key={name} variant="outline" disabled={isBusy} focusableWhenDisabled className="w-full max-sm:h-12 max-sm:text-base" onClick={() => void leave(name)}>
                            <BrandIcon d={icon} />
                            {text}
                        </Button>
                    ))}
                </div>
            )}
            {errors.identity && <FieldError>{errors.identity}</FieldError>}
        </Dialog>
    );
}

const TextButton = ({ children, onClick }: { children: string; onClick: () => void }) => (
    <Button variant="link" className="self-start px-0 max-sm:h-11" onClick={onClick}>
        {children}
    </Button>
);
