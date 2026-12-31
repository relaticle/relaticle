import { ShieldEllipsis } from 'lucide-react';
import { IconDisc } from '../../components/auth/IconDisc';
import { StepCard } from '../../components/auth/StepCard';
import { TextLink } from '../../components/auth/TextLink';
import { CodeField } from '../../components/form/CodeField';
import { FormField } from '../../components/standalone/FormField';
import { PostForm } from '../../components/standalone/PostForm';
import { WideButton } from '../../components/standalone/WideButton';
import { useLeaving } from '../../lib/leaving';
import { useStrings } from '../../lib/strings';

type Props = {
    heading: string;
    account: string | null;
    // Why there is nothing left to answer.
    expired: string | null;
    asksRecoveryCode: boolean;
    action: string;
    exit: { url: string; label: string };
    errors: { code?: string; recovery_code?: string };
};

export default function CodeChallenge({ heading, account, expired, asksRecoveryCode, action, exit, errors }: Props) {
    const t = useStrings();
    const { isLeaving, leave } = useLeaving();

    return (
        <StepCard
            title={heading}
            heading={expired ? t('expired_heading') : heading}
            icon={
                <IconDisc>
                    <ShieldEllipsis />
                </IconDisc>
            }
            isNarrow
        >
            <div className="text-center text-sm">
                {account && <p className="mt-2 font-medium break-all text-gray-700 dark:text-gray-300">{account}</p>}
                <p role={expired ? 'alert' : undefined} className="mt-3 text-gray-500 dark:text-gray-400">
                    {expired ?? t(asksRecoveryCode ? 'recovery_description' : 'description')}
                </p>
            </div>
            {!expired && (
                <PostForm url={action} className="mt-6 flex flex-col gap-5" onSubmit={leave}>
                    {asksRecoveryCode ? (
                        <FormField
                            name="recovery_code"
                            label={t('recovery_code')}
                            placeholder={t('recovery_placeholder')}
                            className="font-mono tracking-wide"
                            autoComplete="off"
                            autoCapitalize="off"
                            autoCorrect="off"
                            spellCheck={false}
                            autoFocus
                            required
                            error={errors.recovery_code}
                        />
                    ) : (
                        <CodeField name="code" label={t('code')} isWide autoFocus error={errors.code} />
                    )}
                    <WideButton type="submit" busy={isLeaving}>
                        {t(isLeaving ? 'verifying' : 'continue')}
                    </WideButton>
                    <TextLink href={`?recovery=${asksRecoveryCode ? 0 : 1}`} className="self-center max-sm:my-0">
                        {t(asksRecoveryCode ? 'use_code' : 'use_recovery_code')}
                    </TextLink>
                </PostForm>
            )}
            <PostForm url={exit.url} className="mt-6 border-t border-gray-200 pt-5 text-center dark:border-gray-800">
                {expired ? (
                    <WideButton type="submit">{exit.label}</WideButton>
                ) : (
                    <button type="submit" className="touch-target relative text-sm font-medium text-gray-500 underline-offset-2 hover:text-gray-950 hover:underline max-sm:min-h-11 max-sm:px-4 dark:text-gray-400 dark:hover:text-white">
                        {exit.label}
                    </button>
                )}
            </PostForm>
        </StepCard>
    );
}
