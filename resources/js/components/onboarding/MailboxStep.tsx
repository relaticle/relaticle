import { cn } from 'cn';
import { Lock } from 'lucide-react';
import { Suspense, useState } from 'react';
import { track } from '../../lib/analytics';
import { part } from '../../lib/part';
import { useSetupAnswer } from '../../lib/setup-answer';
import { useStrings } from '../../lib/strings';
import { ProviderLogo } from '../standalone/ProviderLogo';
import { Benefits } from './Benefits';
import { StepActions, StepHeading } from './OnboardingPage';

export type MailboxQuestion = { providers: string[]; likely: string | null };

export const PROVIDERS: Record<string, string> = { gmail: 'google', azure: 'microsoft' };

const Dialog = part(async () => ({ default: (await import('../Dialog')).Dialog }));

export function MailboxStep({ question: { providers, likely }, url }: { question: MailboxQuestion; url: string }) {
    const t = useStrings();
    const { send, isBusy } = useSetupAnswer();
    const [isSkipping, setIsSkipping] = useState(false);

    const connect = (provider: string) => {
        track(`mailbox_${PROVIDERS[provider]}_started`);
        void send(url, 'POST', { provider });
    };

    const skip = async () => {
        if (await send(url, 'DELETE')) {
            track('mailbox_skipped');
        }
    };

    return (
        <>
            <StepHeading title={t('email.heading')} description={t('email.description')} />
            <div className="mt-6 flex flex-col gap-2.5">
                {providers.map((provider) => (
                    <button
                        key={provider}
                        type="button"
                        disabled={isBusy}
                        className={cn(
                            'flex h-11 w-full items-center justify-center gap-2.5 rounded-lg text-sm font-medium outline-none transition focus-visible:ring-3 focus-visible:ring-ring/50 max-sm:h-12 max-sm:rounded-xl max-sm:text-base',
                            provider === likely
                                ? 'bg-gray-900 text-white shadow-sm hover:bg-gray-800 dark:bg-white dark:text-gray-950 dark:hover:bg-gray-100'
                                : 'bg-white text-gray-950 shadow-xs ring-1 ring-gray-950/10 hover:bg-gray-50 dark:bg-gray-950 dark:text-gray-100 dark:ring-white/15 dark:hover:bg-white/5',
                        )}
                        onClick={() => connect(provider)}
                    >
                        <ProviderLogo name={PROVIDERS[provider] ?? ''} className="size-4.5 shrink-0" />
                        {t(`email.${PROVIDERS[provider]}`)}
                    </button>
                ))}
            </div>
            <p className="mt-3.5 flex items-start gap-2 text-xs/5 text-gray-500 dark:text-gray-400">
                <Lock className="mt-0.5 size-4 shrink-0" />
                {t('email.privacy')}
            </p>
            <Benefits className="mt-7" />
            <StepActions>
                <button
                    type="button"
                    className="touch-target relative mx-auto block rounded-sm text-sm font-medium text-gray-700 underline-offset-2 outline-none hover:underline focus-visible:underline max-sm:-my-2.5 max-sm:min-h-11 dark:text-gray-200"
                    onClick={() => setIsSkipping(true)}
                >
                    {t('email.skip')}
                </button>
            </StepActions>
            {isSkipping && (
                <Suspense>
                    <Dialog
                        heading={t('email.skip_confirm.heading')}
                        description={t('email.skip_confirm.description')}
                        submit={t('email.skip_confirm.submit')}
                        tone="danger"
                        width="lg"
                        busy={isBusy}
                        onSubmit={() => void skip()}
                        onClose={() => setIsSkipping(false)}
                    >
                        <Benefits className="rounded-xl p-4 ring-1 ring-gray-950/5 dark:ring-white/10" />
                    </Dialog>
                </Suspense>
            )}
        </>
    );
}
