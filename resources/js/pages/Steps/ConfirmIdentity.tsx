import { ShieldEllipsis } from 'lucide-react';
import { useState } from 'react';
import { FieldError } from '@/components/ui/field';
import { IconDisc } from '../../components/auth/IconDisc';
import { OrDivider } from '../../components/auth/OrDivider';
import { StepCard } from '../../components/auth/StepCard';
import { ButtonLink } from '../../components/ButtonLink';
import { BrandIcon } from '../../components/settings/BrandIcon';
import { FormField } from '../../components/standalone/FormField';
import { PostForm } from '../../components/standalone/PostForm';
import { paperLook, WideButton, wideLook } from '../../components/standalone/WideButton';
import { useLeaving } from '../../lib/leaving';
import { canUsePasskeys, isCancelled, provePasskey, type PasskeyRoutes } from '../../lib/passkeys';
import { useStrings } from '../../lib/strings';

type Props = {
    error: string | null;
    hasPassword: boolean;
    passkey: PasskeyRoutes | null;
    providers: { name: string; label: string; icon: string; url: string }[];
    action: string;
    errors: { password?: string; identity?: string };
};

export default function ConfirmIdentity({ error, hasPassword, passkey, providers, action, errors }: Props) {
    const t = useStrings();
    const { isLeaving, leave } = useLeaving();

    return (
        <StepCard
            heading={t('heading')}
            icon={
                <IconDisc>
                    <ShieldEllipsis />
                </IconDisc>
            }
        >
            <p className="mt-3 text-center text-sm text-gray-500 dark:text-gray-400">{t('description')}</p>
            {error && <FieldError className="mt-5">{error}</FieldError>}
            {errors.identity && <FieldError className="mt-5">{errors.identity}</FieldError>}
            {hasPassword && (
                <PostForm url={action} className="mt-8 flex flex-col gap-5" onSubmit={leave}>
                    <FormField name="password" type="password" label={t('password')} autoComplete="current-password" autoFocus error={errors.password} />
                    <WideButton type="submit" busy={isLeaving}>
                        {t(isLeaving ? 'verifying' : 'continue')}
                    </WideButton>
                </PostForm>
            )}
            {passkey && (
                <>
                    {hasPassword && <OrDivider text={t('or')} className="mt-6" />}
                    <PasskeyProof routes={passkey} className={hasPassword ? 'mt-6' : 'mt-5'} />
                </>
            )}
            {providers.length > 0 && (
                <div className="mt-5 flex flex-col gap-3">
                    {providers.map(({ name, label, icon, url }) => (
                        <ButtonLink key={name} variant="outline" href={url} className={`${wideLook} ${paperLook}`}>
                            <BrandIcon d={icon} className="size-5 text-gray-400 dark:text-gray-500" />
                            {label}
                        </ButtonLink>
                    ))}
                </div>
            )}
        </StepCard>
    );
}

function PasskeyProof({ routes, className }: { routes: PasskeyRoutes; className: string }) {
    const t = useStrings();
    const [isWaiting, setIsWaiting] = useState(false);
    const [refusal, setRefusal] = useState<string | null>(null);

    const ask = async () => {
        if (!canUsePasskeys()) {
            setRefusal(t('unsupported'));

            return;
        }

        setIsWaiting(true);
        setRefusal(null);

        try {
            window.location.assign((await provePasskey(routes)).redirect);
        } catch (failure) {
            setIsWaiting(false);
            setRefusal(isCancelled(failure) ? null : (failure as Error).message);
        }
    };

    return (
        <div className={`${className} flex flex-col items-center gap-3`}>
            <WideButton variant="outline" busy={isWaiting} onClick={() => void ask()}>
                {t(isWaiting ? 'passkey_waiting' : 'use_passkey')}
            </WideButton>
            {refusal && (
                <>
                    <FieldError className="text-center">{refusal}</FieldError>
                    <WideButton variant="outline" className="h-8 w-auto px-3 max-sm:h-11 max-sm:text-sm" onClick={() => void ask()}>
                        {t('passkey_retry')}
                    </WideButton>
                </>
            )}
        </div>
    );
}
