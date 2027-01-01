import { cn } from 'cn';
import { CircleCheck, Lock } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { FieldError } from '@/components/ui/field';
import { pollStep, useSetupAnswer } from '../../lib/setup-answer';
import { useStrings } from '../../lib/strings';
import { ProviderLogo } from '../standalone/ProviderLogo';
import { WideButton } from '../standalone/WideButton';
import { PROVIDERS } from './MailboxStep';
import { StepActions, StepHeading } from './OnboardingPage';

export type SharingQuestion = {
    mailbox: { provider: string; address: string; isActive: boolean } | null;
    found: string | null;
    tier: string;
    tiers: { value: string; label: string; description: string; isSubjectShown: boolean }[];
};

const SYNC_READ_EVERY = 5000;

export function SharingStep({ question: { mailbox, tier: savedTier, tiers }, url }: { question: SharingQuestion; url: string }) {
    const t = useStrings();
    const { send, errors, isBusy } = useSetupAnswer(['tier']);
    const [tier, setTier] = useState(savedTier);

    // The drawing beside it counts the people as they come in.
    useEffect(() => {
        const timer = window.setInterval(() => !document.hidden && !isBusy && pollStep(), SYNC_READ_EVERY);

        return () => window.clearInterval(timer);
    }, [isBusy]);

    const save = (event: FormEvent) => {
        event.preventDefault();
        void send(url, 'PUT', { tier });
    };

    return (
        <form className="flex min-w-0 flex-1 flex-col" onSubmit={save}>
            <StepHeading title={t('sharing.heading')} description={mailbox?.isActive ? `${t('sharing.syncing')} ${t('sharing.description')}` : t('sharing.description')} />
            {mailbox && (
                <div className="mt-5 flex items-center gap-2.5 text-sm font-medium text-gray-950 dark:text-white">
                    <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-white ring-1 ring-gray-950/10 dark:ring-white/15">
                        <ProviderLogo name={PROVIDERS[mailbox.provider] ?? ''} className="size-4.5 shrink-0" />
                    </span>
                    <span className="truncate">{mailbox.address}</span>
                    {mailbox.isActive && (
                        <span className="ml-auto flex shrink-0 items-center gap-1 text-xs text-success-700 dark:text-success-400">
                            <CircleCheck className="size-3.5" />
                            {t('sharing.connected')}
                        </span>
                    )}
                </div>
            )}
            <div role="radiogroup" aria-label={t('sharing.heading')} className="mt-5 flex flex-col gap-2.5">
                {tiers.map(({ value, label, description, isSubjectShown }) => (
                    <label
                        key={value}
                        className={cn(
                            'flex cursor-pointer items-center gap-3.5 rounded-xl bg-white p-3 pr-3.5 dark:bg-gray-900',
                            value === tier ? 'ring-2 ring-primary-600 outline-4 outline-offset-2 outline-primary-600/15 dark:ring-primary-500 dark:outline-primary-500/20' : 'ring-1 ring-gray-950/10 dark:ring-white/10',
                        )}
                    >
                        <MessageDrawing isSubjectShown={isSubjectShown} />
                        <span className="min-w-0 flex-1 text-sm">
                            <span className="block font-semibold text-gray-950 dark:text-white">{label}</span>
                            <span className="mt-0.5 block text-sm/4.5 text-gray-500 dark:text-gray-400">{description}</span>
                        </span>
                        <input
                            type="radio"
                            name="tier"
                            value={value}
                            checked={value === tier}
                            className="size-4 shrink-0 appearance-none rounded-full bg-white ring-1 ring-gray-950/10 outline-none checked:bg-primary-600 checked:bg-[radial-gradient(circle,white_3px,transparent_3.5px)] checked:ring-0 focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2 dark:bg-white/5 dark:ring-white/20 dark:checked:bg-primary-500 dark:focus-visible:ring-primary-500 dark:focus-visible:ring-offset-gray-900"
                            onChange={() => setTier(value)}
                        />
                    </label>
                ))}
            </div>
            {errors.tier && <FieldError className="mt-2">{errors.tier}</FieldError>}
            <StepActions>
                <WideButton type="submit" busy={isBusy} className="h-10">
                    {t('create.actions.continue')}
                </WideButton>
                <p className="mt-3 flex items-center justify-center gap-1.5 text-sm text-gray-500 dark:text-gray-400">
                    <Lock className="size-3.5" />
                    {t('sharing.footer')}
                </p>
            </StepActions>
        </form>
    );
}

// An email as the others see it: with its subject, or with a lock in the place of it.
const MessageDrawing = ({ isSubjectShown }: { isSubjectShown: boolean }) => (
    <span aria-hidden="true" className="flex h-16 w-21 shrink-0 flex-col gap-1.5 overflow-hidden rounded-lg bg-gray-50 px-2 pt-2 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
        <span className="flex items-center gap-1">
            <span className="size-2.5 shrink-0 rounded-full bg-primary-300" />
            <span className="h-1 w-8 rounded-full bg-gray-400" />
        </span>
        {isSubjectShown ? <span className="h-1.5 w-12 rounded-full bg-gray-700 dark:bg-gray-200" /> : <Lock className="size-2.5 text-gray-400" />}
        <span className="h-1 w-full rounded-full bg-gray-200 dark:bg-white/10" />
        <span className="h-1 w-2/3 rounded-full bg-gray-200 dark:bg-white/10" />
    </span>
);
