import { Box, Mail } from 'lucide-react';
import type { Mailbox } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';

// Stands where the email would, until this mailbox lets us send.
export function SendMissing({ email, grantUrl }: { email: string; grantUrl: string }) {
    const t = useStrings();

    return (
        <div className="flex min-h-0 flex-1 flex-col items-center justify-center gap-4 px-8 py-16 text-center">
            <div aria-hidden="true" className="flex items-center gap-2">
                <div className="relative flex size-16 items-center justify-center">
                    <span className="absolute inset-0 rounded-full border border-dashed border-primary-400/40" />
                    <span className="absolute inset-2 rounded-full border border-primary-500/50" />
                    <span className="flex size-10 items-center justify-center rounded-full bg-primary-50 dark:bg-primary-500/10">
                        <Mail className="size-5 text-primary-600 dark:text-primary-400" />
                    </span>
                </div>
                <span className="w-8 border-t border-dashed border-gray-300 dark:border-gray-600" />
                <div className="flex size-10 items-center justify-center rounded-lg bg-gray-50 ring-1 ring-gray-200 dark:bg-white/5 dark:ring-white/10">
                    <Box className="size-5 text-gray-400 dark:text-gray-500" />
                </div>
            </div>
            <p className="max-w-md text-base font-semibold">{t('composer.grant_send.heading', { email })}</p>
            <p className="max-w-sm text-sm text-muted-foreground">{t('composer.grant_send.description')}</p>
            <ButtonLink size="lg" className="mt-1 px-3 max-sm:h-11" href={grantUrl}>
                {t('composer.actions.grant_send.label')}
            </ButtonLink>
        </div>
    );
}
