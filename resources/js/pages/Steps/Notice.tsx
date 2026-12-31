import { Archive, Clock, FileQuestion, Hourglass, Lock, LogIn } from 'lucide-react';
import { IconDisc } from '../../components/auth/IconDisc';
import { StepCard } from '../../components/auth/StepCard';
import { ButtonLink } from '../../components/ButtonLink';
import { wideLook } from '../../components/standalone/WideButton';
import { useStrings } from '../../lib/strings';

const ICONS = { signed_out: LogIn, forbidden: Lock, not_found: FileQuestion, gone: Archive, record_gone: Archive, expired: Clock, throttled: Hourglass };

// In place of a page that does not open.
export default function Notice({ notice, app }: { notice: keyof typeof ICONS; app: string }) {
    const t = useStrings();
    const Icon = ICONS[notice];

    return (
        <StepCard
            isNarrow
            heading={t('heading')}
            icon={
                <IconDisc tone="neutral">
                    <Icon />
                </IconDisc>
            }
        >
            <p className="mt-2 text-center text-sm text-gray-500 dark:text-gray-400">{t('text')}</p>
            <ButtonLink href={app} className={`mt-6 ${wideLook}`}>
                {t('back')}
            </ButtonLink>
        </StepCard>
    );
}
